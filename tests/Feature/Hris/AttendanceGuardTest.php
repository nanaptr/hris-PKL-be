<?php

namespace Tests\Feature\Hris;

use App\Support\AppSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Absensi yang ditulis karyawan untuk dirinya sendiri lewat /api/records/attendance: jam dari server
class AttendanceGuardTest extends HrisTestCase
{
    private $u;
    private int $photoSeed = 0;
    private const FAR = ['latitude' => -6.2000, 'longitude' => 106.8166];

    protected function setUp(): void
    {
        parent::setUp();
        $this->u = $this->makeUser('s@example.test', 'Staff', 'Product');
        $this->at('2026-11-18 08:10:00');
    }

    private function at(string $t): void
    {
        Carbon::setTestNow(Carbon::parse($t, 'Asia/Jakarta'));
    }

    private function near(): array
    {
        $s = AppSettings::all();

        return ['latitude' => (float) $s['officeLat'], 'longitude' => (float) $s['officeLng']];
    }

    private function rec(array $over = []): array
    {
        return array_merge([
            'email' => 's@example.test', 'rawDate' => '18 Nov 2026', 'date' => '18 Nov 2026',
            'clockIn' => '08:10', 'clockOut' => '—', 'isWithinRadius' => true, 'isOutside' => false,
            'outsideReason' => '', 'lateReason' => '', 'photo' => $this->selfie(++$this->photoSeed),
            'remark' => 'Presensi Tepat Waktu', 'status' => 'Present',
        ], $this->near(), $over);
    }

    private function send(string $id, array $data)
    {
        return $this->actingAsUser($this->u)->putJson("/api/records/attendance/{$id}", ['data' => $data]);
    }

    private function stored(string $id): array
    {
        return \App\Support\PhotoCrypt::decrypt(json_decode(DB::table('records')->where(['collection' => 'attendance', 'id' => $id])->value('data'), true));
    }

    public function test_clock_in_time_comes_from_the_server(): void
    {
        $this->at('2026-11-18 10:30:00');
        // Perangkat mengaku 08:00 padahal jam server 10:30: dicatat 10:30 dan terlambat
        $this->send('1', $this->rec(['clockIn' => '08:00']))->assertOk();
        $r = $this->stored('1');
        $this->assertSame('10:30', $r['clockIn']);
        $this->assertSame('08:00', $r['clockInDeviceTime']);
        $this->assertSame('Late', $r['status']);
        $this->assertStringContainsString('alasan belum diisi', $r['remark']);

        // Jam perangkat sesuai dan terlambat tanpa alasan: ditolak
        DB::table('records')->where(['collection' => 'attendance', 'id' => '1'])->delete();
        $this->send('2', $this->rec(['clockIn' => '10:30']))->assertStatus(422);
        $this->send('2', $this->rec(['clockIn' => '10:30', 'lateReason' => 'Macet']))->assertOk();
        $this->assertArrayNotHasKey('clockInDeviceTime', $this->stored('2'));
    }

    public function test_only_one_clock_in_per_day(): void
    {
        $this->send('1', $this->rec())->assertOk();
        // Clock In kedua (catatan baru) di hari yang sama ditolak dan tidak menimpa yang pertama
        $this->send('2', $this->rec())->assertStatus(422)->assertSee('sudah Clock In hari ini', false);
        $this->assertSame('08:10', $this->stored('1')['clockIn']);
        $this->assertNull(DB::table('records')->where(['collection' => 'attendance', 'id' => '2'])->value('id'));

        // Setelah Clock Out pun tetap tidak bisa Clock In lagi hari itu
        $this->at('2026-11-18 17:45:00');
        $this->send('1', array_merge($this->stored('1'), ['clockOut' => '17:45']))->assertOk();
        $this->send('3', $this->rec())->assertStatus(422);

        // Besok boleh Clock In lagi
        $this->at('2026-11-19 08:05:00');
        $this->send('4', $this->rec(['rawDate' => '19 Nov 2026', 'date' => '19 Nov 2026', 'clockIn' => '08:05']))->assertOk();
    }

    public function test_radius_is_computed_by_the_server(): void
    {
        // Mengaku di dalam radius tapi koordinat jauh: wajib alasan
        $this->send('1', $this->rec(self::FAR))->assertStatus(422);
        $this->send('1', $this->rec(self::FAR + ['outsideReason' => 'Meeting client']))->assertOk();
        $r = $this->stored('1');
        $this->assertFalse($r['isWithinRadius']);
        $this->assertTrue($r['isOutside']);
        $this->assertGreaterThan(1000, $r['distanceMeters']);

        $this->send('2', $this->rec(['latitude' => null, 'longitude' => null]))->assertStatus(422);
        $this->send('2', $this->rec(['photo' => 'simulated_live_selfie']))->assertStatus(422);
    }

    public function test_only_today_and_open_records_can_be_created(): void
    {
        $this->send('1', $this->rec(['rawDate' => '17 Nov 2026', 'date' => '17 Nov 2026']))->assertStatus(422);
        $this->send('1', $this->rec(['rawDate' => '19 Nov 2026', 'date' => '19 Nov 2026']))->assertStatus(422);
        $this->send('1', $this->rec(['clockOut' => '17:30', 'remark' => 'Sakit']))->assertStatus(422);
        $this->send('1', $this->rec())->assertOk();
    }

    public function test_clock_in_data_cannot_be_edited_by_the_owner(): void
    {
        $this->at('2026-11-18 10:00:00');
        $this->send('1', $this->rec(['clockIn' => '10:00', 'lateReason' => 'Macet']))->assertOk();
        $before = $this->stored('1');

        $this->send('1', $this->rec(['clockIn' => '08:00', 'status' => 'Present', 'photo' => 'data:image/png;base64,BBBB',
            'lateReason' => ''] + self::FAR))->assertOk();
        $after = $this->stored('1');
        foreach (['clockIn', 'status', 'photo', 'lateReason', 'latitude', 'isWithinRadius', 'remark'] as $k) {
            $this->assertSame($before[$k], $after[$k], $k);
        }
    }

    public function test_clock_out_uses_server_time_and_is_final(): void
    {
        $this->send('1', $this->rec())->assertOk();

        $this->at('2026-11-18 12:00:00');
        // Pulang awal tanpa alasan ditolak; penanda lupa Clock Out tidak bisa dipakai untuk melewatinya
        $this->send('1', $this->rec(['clockOut' => '12:00', 'remark' => 'Selesai Jam Kerja']))->assertStatus(422);
        $this->send('1', $this->rec(['clockOut' => '12:00', 'remark' => 'Selesai Jam Kerja', 'forgotClockOut' => true]))->assertStatus(422);
        // Perangkat mengaku sudah 17:30: jam server dipakai, pulang awal tetap wajib alasan
        $this->send('1', $this->rec(['clockOut' => '17:30', 'remark' => 'Sakit']))->assertOk();
        $r = $this->stored('1');
        $this->assertSame('12:00', $r['clockOut']);
        $this->assertSame('03h 50m', $r['duration']);
        $this->assertSame('17:30', $r['clockOutDeviceTime']);

        // Sudah ditutup: tidak bisa diubah lagi
        $this->send('1', $this->rec(['clockOut' => '18:00', 'remark' => 'Selesai Jam Kerja']))->assertOk();
        $this->assertSame('12:00', $this->stored('1')['clockOut']);
        $this->assertSame('Sakit', $this->stored('1')['remark']);
    }

    public function test_past_records_only_accept_the_forgot_clock_out_mark(): void
    {
        $this->send('1', $this->rec())->assertOk();
        $this->at('2026-11-19 09:00:00');

        $this->send('1', $this->rec(['clockOut' => '17:30', 'remark' => 'Selesai Jam Kerja']))->assertStatus(422);
        $this->send('1', $this->rec(['forgotClockOut' => true, 'duration' => '—', 'remark' => 'Direset oleh sistem — tidak melakukan Clock Out']))->assertOk();
        // Lupa Clock Out: ditutup dengan jam pulang (17:30) dan durasi kerja tetap dihitung
        $r = $this->stored('1');
        $this->assertTrue($r['forgotClockOut']);
        $this->assertTrue($r['isSystemClockOut']);
        $this->assertSame('17:30', $r['clockOut']);
        $this->assertSame('09h 20m', $r['duration']);
        $this->assertStringStartsWith('Direset oleh sistem', $r['remark']);
    }

    public function test_selfie_must_be_a_real_unused_camera_photo(): void
    {
        $this->send('1', $this->rec(['photo' => 'data:image/jpeg;base64,AAAA']))->assertStatus(422)->assertSee('selfie live wajib', false);       // bukan gambar
        $this->send('1', $this->rec(['photo' => 'data:text/html;base64,PGI+']))->assertStatus(422);         // bukan foto
        $this->send('1', $this->rec(['photo' => $this->selfie(1, 64, 48)]))->assertStatus(422)->assertSee('Ukuran foto', false);              // terlalu kecil
        $this->send('1', $this->rec(['photo' => $this->selfie(1, 320, 240, true)]))->assertStatus(422)->assertSee('kamera tertutup', false);      // polos / kamera tertutup
        $photo = $this->selfie(77);
        $this->send('1', $this->rec(['photo' => $photo]))->assertOk();
        $this->assertSame(64, strlen($this->stored('1')['photoHash']));

        // Foto lama dipakai lagi untuk Clock In hari berikutnya: ditolak
        $this->at('2026-11-19 08:05:00');
        $next = ['rawDate' => '19 Nov 2026', 'date' => '19 Nov 2026', 'clockIn' => '08:05'];
        $this->send('2', $this->rec($next + ['photo' => $photo]))->assertStatus(422)->assertSee('sudah pernah dipakai', false);
        $this->send('2', $this->rec($next))->assertOk();
    }

    public function test_employee_cannot_write_attendance_for_someone_else(): void
    {
        $this->makeUser('o@example.test', 'Staff', 'Product');
        $this->send('1', $this->rec(['email' => 'o@example.test']))->assertStatus(403);
        $this->assertSame(0, DB::table('records')->where('collection', 'attendance')->count());
    }

    public function test_hr_correction_requires_a_reason_keeps_evidence_and_is_audited(): void
    {
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $put = fn ($id, $over) => $this->actingAsUser($hr)->putJson("/api/records/attendance/{$id}", ['data' => $this->rec($over)]);
        $past = ['rawDate' => '10 Nov 2026', 'date' => '10 Nov 2026', 'clockIn' => '08:00', 'clockOut' => '17:30', 'remark' => 'Koreksi'];

        // Catatan baru untuk karyawan yang lupa absen
        $put('9', $past)->assertStatus(422)->assertSee('Alasan koreksi', false);                                                       // tanpa alasan koreksi
        $put('9', $past + ['correctionNote' => 'Lupa'])->assertStatus(422)->assertSee('minimal 5', false);               // alasan terlalu pendek
        $put('9', ['rawDate' => '20 Nov 2026', 'date' => '20 Nov 2026', 'correctionNote' => 'Tugas luar kota'] + $past)->assertStatus(422)->assertSee('akan datang', false); // tanggal depan
        $put('9', ['clockOut' => '07:00', 'correctionNote' => 'Tugas luar kota'] + $past)->assertStatus(422)->assertSee('setelah jam Clock In', false);    // pulang sebelum masuk
        $put('9', ['email' => 'nobody@example.test', 'correctionNote' => 'Tugas luar kota'] + $past)->assertStatus(422)->assertSee('tidak ditemukan', false);
        $put('9', $past + ['correctionNote' => 'Tugas luar kota'])->assertOk();
        $r = $this->stored('9');
        $this->assertSame('09h 30m', $r['duration']);
        $this->assertSame('Present', $r['status']);
        $this->assertTrue($r['isHrCorrection']);
        $this->assertArrayNotHasKey('photo', $r, 'HR tidak bisa membuat foto selfie');
        $this->assertDatabaseHas('approval_logs', ['subject_type' => 'Attendance', 'subject_ref' => '9', 'action' => 'hr_created', 'actor_user_id' => $hr->id]);

        // Koreksi catatan Clock In karyawan: jam berubah, bukti (foto, GPS) tetap
        $this->send('1', $this->rec())->assertOk();
        $before = $this->stored('1');
        $this->at('2026-11-18 18:00:00');
        $put('1', ['clockIn' => '07:55', 'clockOut' => '17:00', 'photo' => $this->selfie(999), 'correctionNote' => 'Mesin absen error'] + self::FAR)->assertOk();
        $after = $this->stored('1');
        $this->assertSame('07:55', $after['clockIn']);
        $this->assertSame('17:00', $after['clockOut']);
        foreach (['photo', 'photoHash', 'latitude', 'longitude', 'clockInServerAt'] as $k) {
            $this->assertSame($before[$k], $after[$k], $k);
        }
        $log = DB::table('approval_logs')->where(['subject_ref' => '1', 'action' => 'hr_corrected'])->first();
        $notes = json_decode($log->notes, true);
        $this->assertSame('Mesin absen error', $notes['reason']);
        $this->assertSame(['08:10', '07:55'], $notes['changes']['clockIn']);
        $this->assertArrayNotHasKey('photo', $notes['changes']);

        // Tanggal dan pemilik tidak bisa diganti; HR tidak bisa mengambil alih catatan orang lain
        $put('1', ['rawDate' => '17 Nov 2026', 'date' => '17 Nov 2026', 'correctionNote' => 'Salah tanggal'])->assertStatus(422)->assertSee('tidak bisa diubah', false);
        $put('1', ['email' => 'hr@example.test', 'correctionNote' => 'Pindah pemilik'])->assertStatus(403);

        // Hapus juga tercatat
        $this->actingAsUser($hr)->deleteJson('/api/records/attendance/1')->assertOk();
        $this->assertDatabaseHas('approval_logs', ['subject_ref' => '1', 'action' => 'deleted', 'actor_user_id' => $hr->id]);
    }

    public function test_forgot_clock_out_mark_from_another_browser_closes_the_record_from_server_data(): void
    {
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        $this->send('1', $this->rec())->assertOk();
        $before = DB::table('records')->where('id', '1')->value('data');

        $this->at('2026-11-19 09:00:00');
        $mark = ['forgotClockOut' => true, 'duration' => '—', 'remark' => 'Direset oleh sistem — tidak melakukan Clock Out'];
        foreach ([$hr, $pm] as $viewer) {
            $this->actingAsUser($viewer)->putJson('/api/records/attendance/1', ['data' => $this->rec($mark)])
                ->assertOk()->assertJson(['ignored' => true]);
            // Catatan yang sudah dihapus server tidak dihidupkan lagi oleh salinan lama di browser
            $this->actingAsUser($viewer)->putJson('/api/records/attendance/old', ['data' => $this->rec($mark)])->assertOk();
        }
        // Isi dari browser lain diabaikan, tetapi catatan lama yang masih terbuka ditutup server sampai jam pulang
        $old = json_decode($before, true);
        $now = json_decode(DB::table('records')->where('id', '1')->value('data'), true);
        $this->assertSame('17:30', $now['clockOut']);
        $this->assertSame('09h 20m', $now['duration']);
        $this->assertSame($old['photo'], $now['photo']);
        $this->assertSame($old['clockIn'], $now['clockIn']);
        $this->assertFalse(DB::table('records')->where('id', 'old')->exists());
        $this->assertSame(0, DB::table('approval_logs')->where('subject_type', 'Attendance')->count());
    }

    public function test_scheduled_command_keeps_the_work_duration_for_forgotten_clock_outs(): void
    {
        $this->send('1', $this->rec())->assertOk();                                   // 08:10, lupa Clock Out
        $this->at('2026-11-18 18:20:00');
        $other = $this->makeUser('late@example.test', 'Staff', 'Product');
        $this->actingAsUser($other)->putJson('/api/records/attendance/2', ['data' => $this->rec(['email' => 'late@example.test', 'clockIn' => '18:20', 'lateReason' => 'Shift malam'])])->assertOk();
        // Catatan lama yang dulu ditutup 23:59 tanpa durasi
        $legacy = $this->rec(['email' => 'x@example.test', 'rawDate' => '17 Nov 2026', 'date' => '17 Nov 2026', 'clockIn' => '09:00', 'clockOut' => '23:59', 'isSystemClockOut' => true, 'forgotClockOut' => true, 'duration' => '—']);
        DB::table('records')->insert(['collection' => 'attendance', 'id' => '3', 'owner_email' => 'x@example.test', 'data' => json_encode($legacy), 'created_at' => now(), 'updated_at' => now()]);

        $this->at('2026-11-19 00:05:00');
        $this->artisan('attendance:auto-clockout')->assertSuccessful();

        $this->assertSame(['17:30', '09h 20m'], [$this->stored('1')['clockOut'], $this->stored('1')['duration']]);
        $this->assertSame(['18:20', '00h 00m'], [$this->stored('2')['clockOut'], $this->stored('2')['duration']]); // masuk setelah jam pulang
        $this->assertSame(['17:30', '08h 30m'], [$this->stored('3')['clockOut'], $this->stored('3')['duration']]);
        $this->assertTrue($this->stored('1')['forgotClockOut']);
    }

    public function test_end_of_day_job_at_2359_also_closes_todays_open_record(): void
    {
        $this->send('1', $this->rec())->assertOk();                       // 18 Nov 08:10, belum Clock Out
        $this->at('2026-11-18 23:59:00');
        $this->artisan('attendance:auto-clockout')->assertSuccessful();   // tanpa --today: catatan hari ini belum ditutup
        $this->assertSame('—', $this->stored('1')['clockOut']);
        $this->artisan('attendance:auto-clockout --today')->assertSuccessful();
        $this->assertSame(['17:30', '09h 20m', true], [$this->stored('1')['clockOut'], $this->stored('1')['duration'], $this->stored('1')['forgotClockOut']]);
    }

    public function test_early_clock_out_follows_the_end_time_and_late_work_is_not_overtime(): void
    {
        // Masuk 08:10, keluar 17:00: lebih dari 8 jam tetapi sebelum jam pulang 17:30 = pulang awal
        $this->send('1', $this->rec())->assertOk();
        $this->at('2026-11-18 17:00:00');
        $this->send('1', $this->rec(['clockOut' => '17:00', 'remark' => 'Selesai Jam Kerja']))
            ->assertStatus(422)->assertSee('sebelum jam pulang (17:30)', false);

        // Datang terlambat 10:00 lalu pulang 17:35: hanya 7,5 jam, tetapi sudah lewat jam pulang = bukan pulang awal
        $this->at('2026-11-19 10:00:00');
        $day = ['rawDate' => '19 Nov 2026', 'date' => '19 Nov 2026', 'clockIn' => '10:00', 'lateReason' => 'Macet'];
        $this->send('2', $this->rec($day))->assertOk();
        $this->at('2026-11-19 21:00:00');
        // Kerja sampai 21:00 tidak menjadi lembur: label lembur otomatis dibuang, tidak ada pengajuan lembur
        $this->send('2', $this->rec($day + ['clockOut' => '21:00', 'remark' => 'Selesai Jam Kerja (Lembur)']))->assertOk();
        $this->assertSame('Selesai Jam Kerja', $this->stored('2')['remark']);
        $this->assertSame(0, DB::table('records')->where('collection', 'overtime')->count());
    }

    public function test_owner_identity_on_attendance_comes_from_the_employees_table(): void
    {
        DB::table('employees')->where('user_id', $this->u->id)->update(['name' => 'Saher Putra', 'nik' => '1001003252']);
        $this->send('A-NAME', $this->rec(['name' => 'Rizky Saputra', 'initials' => 'RS', 'empId' => 'EMP-001']))->assertOk();
        $d = $this->stored('A-NAME');
        $this->assertSame('Saher Putra', $d['name']);
        $this->assertSame('SP', $d['initials']);
        $this->assertSame('1001003252', $d['empId']);
    }
}
