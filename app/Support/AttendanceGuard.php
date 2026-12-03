<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penjaga absensi yang ditulis karyawan untuk dirinya sendiri (PUT /api/records/attendance/{id}).
 * Bentuk data tetap mengikuti FE; server yang menentukan nilai penting:
 *  - Clock In baru: hanya untuk hari ini, masih terbuka, jam Clock In = jam server, jarak/radius dihitung server
 *    dari koordinat GPS, foto selfie live wajib, di luar radius & terlambat wajib alasan.
 *  - Ubah catatan: data Clock In (jam, tanggal, lokasi, foto, status, alasan) selalu dikembalikan ke yang tersimpan;
 *    satu-satunya perubahan yang diterima adalah Clock Out (sekali, hari itu, jam = jam server) dan penanda
 *    lupa Clock Out untuk catatan hari sebelumnya.
 * Koreksi oleh HR untuk karyawan lain: lihat hrWrite(). Penanda lupa Clock Out dari browser orang lain: isAutoMark().
 */
class AttendanceGuard
{
    /** Kolom Clock In yang tidak boleh diubah pemilik setelah tersimpan. */
    private const CLOCK_IN_FIELDS = [
        'clockIn', 'date', 'rawDate', 'email', 'photo', 'latitude', 'longitude', 'distanceMeters',
        'isWithinRadius', 'isOutside', 'outsideReason', 'lateReason', 'status', 'location', 'reason',
        'clockInServerAt', 'clockInDeviceTime', 'photoHash',
    ];

    /** Kolom Clock Out yang tidak boleh diubah lagi setelah catatan ditutup. */
    private const CLOCK_OUT_FIELDS = [
        'clockOut', 'clockOutDate', 'duration', 'remark', 'forgotClockOut', 'isSystemClockOut',
        'clockOutServerAt', 'clockOutDeviceTime',
    ];

    /** Selisih jam perangkat vs server yang masih dianggap wajar (menit). */
    private const DEVICE_TOLERANCE_MIN = 2;

    public static function selfWrite(array $data, ?array $old, ?Carbon $now = null): array
    {
        $now = ($now ?: now(config('hris.timezone')))->copy();

        return $old ? self::update($data, $old, $now) : self::create($data, $now);
    }

    private static function create(array $d, Carbon $now): array
    {
        $today = $now->format('d M Y');
        $hm = $now->format('H:i');

        abort_unless(($d['rawDate'] ?? null) === $today, 422, 'Absensi hanya bisa dicatat untuk hari ini.');
        abort_unless(self::isOpen($d['clockOut'] ?? ''), 422, 'Clock In baru tidak boleh langsung berisi Clock Out.');
        $d['date'] = $today;
        unset($d['forgotClockOut'], $d['isSystemClockOut'], $d['clockOutDate'], $d['clockOutServerAt'], $d['clockOutDeviceTime']);

        // Foto selfie live wajib (aturan tetap): harus gambar kamera yang terbaca dan belum pernah dipakai
        $d['photoHash'] = self::checkPhoto((string) ($d['photo'] ?? ''), strtolower((string) ($d['email'] ?? '')), (string) ($d['id'] ?? ''));

        // Radius dihitung server dari koordinat GPS, bukan dari klaim perangkat
        $lat = $d['latitude'] ?? null;
        $lng = $d['longitude'] ?? null;
        abort_unless(is_numeric($lat) && is_numeric($lng), 422, 'Lokasi GPS wajib saat Clock In. Aktifkan GPS lalu coba lagi.');
        $s = AppSettings::all();
        $dist = Geo::distanceMeters((float) $lat, (float) $lng, (float) $s['officeLat'], (float) $s['officeLng']);
        $within = $dist <= (float) $s['workRadius'];
        $outsideReason = trim((string) ($d['outsideReason'] ?? ''));
        abort_if(!$within && $outsideReason === '', 422,
            'Lokasi Anda di luar radius kantor (' . (int) round($dist) . ' m). Alasan berada di luar kantor wajib diisi.');
        $d['distanceMeters'] = (int) round($dist);
        $d['isWithinRadius'] = $within;
        $d['isOutside'] = !$within;
        $d['outsideReason'] = $within ? '' : $outsideReason;
        $d['location'] = $within ? 'In Office' : "Outside ({$outsideReason})";

        // Jam Clock In = jam server
        $device = self::hm($d['clockIn'] ?? null);
        $d['clockIn'] = $hm;
        $d['clockInServerAt'] = $now->toIso8601String();
        $drift = $device === null || abs(self::minutes($device) - self::minutes($hm)) > self::DEVICE_TOLERANCE_MIN;
        if ($drift) {
            $d['clockInDeviceTime'] = $device;
        } else {
            unset($d['clockInDeviceTime']);
        }

        $late = $hm . ':00' > config('hris.attendance.late_after');
        $deviceLate = $device !== null && $device . ':00' > config('hris.attendance.late_after');
        $lateReason = trim((string) ($d['lateReason'] ?? ''));
        abort_if($late && $lateReason === '' && (!$drift || $deviceLate), 422, 'Keterangan wajib diisi karena Clock In dilakukan terlambat.');
        $d['status'] = $late ? 'Late' : 'Present';
        if ($late) {
            $start = str_replace('.', ':', (string) $s['workStartTime']);
            $d['remark'] = "Terlambat ({$hm}) — Batas {$start} WIB" . ($lateReason === '' ? ' · alasan belum diisi (jam perangkat tidak sesuai)' : '');
        } else {
            $d['remark'] = $within ? 'Presensi Tepat Waktu' : $outsideReason;
        }

        return $d;
    }

    private static function update(array $d, array $old, Carbon $now): array
    {
        // Data Clock In selalu mengikuti yang tersimpan (salinan lama di perangkat tidak menimpa koreksi server)
        foreach (self::CLOCK_IN_FIELDS as $k) {
            if (array_key_exists($k, $old)) {
                $d[$k] = $old[$k];
            } else {
                unset($d[$k]);
            }
        }

        $wasOpen = self::isOpen($old['clockOut'] ?? '');
        $nowOpen = self::isOpen($d['clockOut'] ?? '');
        $isToday = ($old['rawDate'] ?? null) === $now->format('d M Y');

        if (!$wasOpen) {
            // Sudah ditutup: Clock Out tidak bisa diubah lagi oleh pemilik
            return self::restore($d, $old, self::CLOCK_OUT_FIELDS);
        }

        if ($nowOpen) {
            // Masih terbuka. Penanda lupa Clock Out hanya untuk catatan hari sebelumnya (diisi aplikasi otomatis)
            if ($isToday || empty($d['forgotClockOut'])) {
                return self::restore($d, $old, self::CLOCK_OUT_FIELDS);
            }
            // Lupa Clock Out: ditutup dengan jam pulang dan durasi kerja tetap dihitung (lihat ForgotClockOut)
            return ForgotClockOut::close($d);
        }

        // Clock Out: hanya untuk catatan hari ini (catatan lama ditutup otomatis oleh server pukul 00:05)
        abort_unless($isToday, 422, 'Clock Out hanya bisa dilakukan untuk absensi hari ini.');
        $hm = $now->format('H:i');
        $device = self::hm($d['clockOut']);
        $in = self::hm($old['clockIn'] ?? null) ?? $hm;
        $d['clockOut'] = $hm;
        $d['clockOutServerAt'] = $now->toIso8601String();
        $drift = $device === null || abs(self::minutes($device) - self::minutes($hm)) > self::DEVICE_TOLERANCE_MIN;
        if ($drift) {
            $d['clockOutDeviceTime'] = $device;
        } else {
            unset($d['clockOutDeviceTime']);
        }
        foreach (['forgotClockOut', 'isSystemClockOut', 'clockOutDate'] as $k) {
            if (array_key_exists($k, $old)) {
                $d[$k] = $old[$k];
            } else {
                unset($d[$k]);
            }
        }

        $worked = max(0, self::minutes($hm) - self::minutes($in));
        $d['duration'] = sprintf('%02dh %02dm', intdiv($worked, 60), $worked % 60);
        // Pulang awal = Clock Out sebelum jam pulang (Pengaturan). Bekerja melewati jam pulang tidak dihitung lembur;
        // lembur hanya lewat form lembur (koleksi 'overtime').
        $endTime = self::endTime();
        $early = self::minutes($hm) < self::minutes($endTime);
        $deviceEarly = $device !== null && self::minutes($device) < self::minutes($endTime);
        $remark = trim((string) ($d['remark'] ?? ''));
        $noReason = $remark === '' || str_contains($remark, 'Selesai Jam Kerja') || str_starts_with($remark, 'Presensi Tepat Waktu') || str_starts_with($remark, 'Terlambat (');
        if (!$early && str_contains($remark, '(Lembur)')) {
            $d['remark'] = trim(str_replace('(Lembur)', '', $remark)); // label lembur otomatis dari aplikasi lama
        }
        if ($early && $noReason) {
            abort_if(!$drift || $deviceEarly, 422,
                "Keterangan wajib diisi karena Clock Out sebelum jam pulang ({$endTime}).");
            $d['remark'] = 'Pulang awal — alasan belum diisi (jam perangkat tidak sesuai)';
        }

        return $d;
    }

    // Penanda lupa Clock Out yang dibuat browser (attendance.js) untuk catatan orang lain, mis. saat HR membuka aplikasi
    public static function isAutoMark(array $d): bool
    {
        return !empty($d['forgotClockOut'])
            && self::isOpen($d['clockOut'] ?? '')
            && str_starts_with(trim((string) ($d['remark'] ?? '')), 'Direset oleh sistem');
    }

    // Koreksi absensi karyawan lain oleh HR
    public static function hrWrite(array $d, ?array $old, string $owner, $actor, ?Carbon $now = null): array
    {
        $now = ($now ?: now(config('hris.timezone')))->copy();

        $note = trim((string) ($d['correctionNote'] ?? ''));
        abort_if(mb_strlen($note) < 5, 422, 'Alasan koreksi absensi wajib diisi (minimal 5 karakter).');
        abort_unless(DB::table('users')->whereRaw('lower(email) = ?', [$owner])->exists(), 422, 'Karyawan dengan email ini tidak ditemukan.');

        $raw = (string) ($d['rawDate'] ?? '');
        $date = self::parseDate($raw);
        abort_unless($date, 422, 'Tanggal absensi tidak valid (format: 18 Nov 2026).');
        abort_if($date->gt($now->copy()->startOfDay()), 422, 'Absensi tidak bisa dibuat untuk tanggal yang akan datang.');
        if ($old) {
            abort_unless(($old['rawDate'] ?? null) === $raw, 422, 'Tanggal absensi tidak bisa diubah. Hapus lalu buat catatan baru.');
        } else {
            $dup = DB::table('records')->where(['collection' => 'attendance', 'owner_email' => $owner])
                ->where('id', '!=', (string) ($d['id'] ?? ''))->whereRaw("data->>'rawDate' = ?", [$raw])->exists();
            abort_if($dup, 422, 'Sudah ada catatan absensi karyawan ini di tanggal tersebut. Koreksi catatan itu.');
        }

        $in = self::hm($d['clockIn'] ?? null);
        abort_unless($in !== null && self::validHm($in), 422, 'Jam Clock In tidak valid (format HH:MM).');
        $closed = !self::isOpen($d['clockOut'] ?? '');
        $out = $closed ? self::hm($d['clockOut']) : null;
        abort_if($closed && ($out === null || !self::validHm($out)), 422, 'Jam Clock Out tidak valid (format HH:MM).');
        abort_if($closed && self::minutes($out) <= self::minutes($in), 422, 'Jam Clock Out harus setelah jam Clock In.');
        abort_if($closed && $date->isSameDay($now) && self::minutes($out) > self::minutes($now->format('H:i')), 422,
            'Jam Clock Out tidak boleh melewati jam sekarang.');
        abort_if(!$closed && $date->isSameDay($now) && self::minutes($in) > self::minutes($now->format('H:i')), 422,
            'Jam Clock In tidak boleh melewati jam sekarang.');

        // Bukti dari karyawan tidak bisa dibuat atau diganti HR
        foreach (['photo', 'photoHash', 'latitude', 'longitude', 'distanceMeters', 'isWithinRadius', 'isOutside',
            'clockInServerAt', 'clockInDeviceTime', 'clockOutServerAt', 'clockOutDeviceTime'] as $k) {
            if ($old && array_key_exists($k, $old)) {
                $d[$k] = $old[$k];
            } else {
                unset($d[$k]);
            }
        }

        $d['email'] = $owner;
        $d['date'] = $raw;
        $d['clockIn'] = $in;
        $d['clockOut'] = $closed ? $out : '—';
        $late = $in . ':00' > config('hris.attendance.late_after');
        $d['status'] = $late ? 'Late' : 'Present';
        if ($closed) {
            $worked = self::minutes($out) - self::minutes($in);
            $d['duration'] = sprintf('%02dh %02dm', intdiv($worked, 60), $worked % 60);
            unset($d['forgotClockOut'], $d['isSystemClockOut'], $d['clockOutDate']);
        } else {
            $d['duration'] = '—';
        }
        $d['remark'] = 'Koreksi HR: ' . $note;
        $d['correctionNote'] = $note;
        $d['isHrCorrection'] = true;
        $d['correctedBy'] = $actor ? ($actor->employee->name ?? $actor->email) : null;
        $d['correctedAt'] = $now->toIso8601String();

        return $d;
    }

    /** Ringkasan perubahan untuk log audit (tanpa foto). */
    public static function diff(?array $old, array $new): array
    {
        $skip = ['photo', 'photoHash', 'id', '_updatedAt', 'correctedAt'];
        $out = [];
        foreach (array_unique(array_merge(array_keys($old ?? []), array_keys($new))) as $k) {
            if (in_array($k, $skip, true)) {
                continue;
            }
            $a = $old[$k] ?? null;
            $b = $new[$k] ?? null;
            if ($a != $b) {
                $out[$k] = [$a, $b];
            }
        }

        return $out;
    }

    // Foto selfie harus gambar JPEG/PNG/WebP yang benar-benar terbaca, berukuran wajar, tidak kosong
    private static function checkPhoto(string $url, string $owner, string $id): string
    {
        $bad = 'Foto selfie live wajib saat Clock In. Ambil ulang foto dari kamera.';
        abort_unless(preg_match('#^data:image/(jpeg|jpg|png|webp);base64,(.+)$#s', $url, $m), 422, $bad);
        $bin = base64_decode(preg_replace('/\s+/', '', $m[2]), true);
        $info = $bin !== false ? @getimagesizefromstring($bin) : false;
        abort_unless($info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true), 422, $bad);
        abort_unless($info[0] >= 160 && $info[1] >= 120 && $info[0] <= 4000 && $info[1] <= 4000, 422,
            'Ukuran foto selfie tidak sesuai. Ambil ulang foto dari kamera.');
        abort_if(self::isBlank($bin), 422, 'Foto selfie kosong atau kamera tertutup. Ambil ulang foto dari kamera.');

        $hash = hash('sha256', $bin);
        $reused = DB::table('records')->where(['collection' => 'attendance', 'owner_email' => $owner])
            ->where('id', '!=', $id)->whereRaw("data->>'photoHash' = ?", [$hash])->exists();
        abort_if($reused, 422, 'Foto selfie ini sudah pernah dipakai. Ambil foto baru dari kamera.');

        return $hash;
    }

    /** Gambar nyaris satu warna (sebaran kecerahan sangat kecil). Tanpa GD: tidak diperiksa. */
    private static function isBlank(string $bin): bool
    {
        if (!function_exists('imagecreatefromstring')) {
            return false;
        }
        $img = @imagecreatefromstring($bin);
        if (!$img) {
            return false;
        }
        $small = imagecreatetruecolor(32, 24);
        imagecopyresampled($small, $img, 0, 0, 0, 0, 32, 24, imagesx($img), imagesy($img));
        $sum = $sq = 0;
        for ($x = 0; $x < 32; $x++) {
            for ($y = 0; $y < 24; $y++) {
                $c = imagecolorat($small, $x, $y);
                $l = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
                $sum += $l;
                $sq += $l * $l;
            }
        }
        $n = 32 * 24;
        $sd = sqrt(max(0, $sq / $n - ($sum / $n) ** 2));

        return $sd < 3;
    }

    private static function parseDate(string $raw): ?Carbon
    {
        try {
            $d = Carbon::createFromFormat('!d M Y', $raw, config('hris.timezone'));
        } catch (\Throwable $e) {
            return null;
        }

        return $d && $d->format('d M Y') === $raw ? $d : null;
    }

    private static function validHm(string $hm): bool
    {
        [$h, $m] = array_map('intval', explode(':', $hm));

        return $h <= 23 && $m <= 59;
    }

    /** Jam pulang dari Pengaturan (HH:MM). */
    public static function endTime(): string
    {
        $t = str_replace('.', ':', (string) AppSettings::all()['workEndTime']);

        return self::hm($t) ?? '17:30';
    }

    private static function restore(array $d, array $old, array $keys): array
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $old)) {
                $d[$k] = $old[$k];
            } else {
                unset($d[$k]);
            }
        }

        return $d;
    }

    private static function isOpen($v): bool
    {
        return in_array(trim((string) $v), ['', '—', '-'], true);
    }

    private static function hm($t): ?string
    {
        if (!preg_match('/^(\d{1,2})[:.](\d{2})/', trim((string) $t), $m)) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    private static function minutes(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm));

        return $h * 60 + $m;
    }
}
