<?php

namespace App\Support;

use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aturan pengajuan cuti baru (records 'leaves'), diperiksa server supaya tidak bisa dilewati dari browser:
 *  - tanggal mulai/selesai tidak boleh di hari libur (Sabtu, Minggu, libur nasional/cuti bersama);
 *  - jumlah hari = hari kerja dalam rentang (dihitung server, bukan dari klien);
 *  - cuti tahunan: minimal H-leaveNoticeDays (hari kalender), maks. maxLeavePerRequest hari, dan tidak melebihi sisa kuota
 *    (sisa sudah dikurangi pengajuan yang masih menunggu, lihat LeaveBalance);
 *  - cuti sakit (dan jenis lain) boleh diajukan kapan saja, tanpa batas H-.
 */
class LeaveGuard
{
    public static function create(array $d, string $owner, ?Carbon $today = null): array
    {
        $tz = config('hris.timezone') ?: 'Asia/Jakarta';
        $today = ($today ?: now($tz))->copy()->startOfDay();
        $type = (string) ($d['leaveType'] ?? $d['type'] ?? '');

        [$start, $end] = self::range($d, $tz);
        abort_if(!$start || !$end, 422, 'Tanggal mulai dan selesai cuti wajib diisi.');
        abort_if($end->lt($start), 422, 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
        abort_if($start->diffInDays($end) > 366, 422, 'Rentang cuti terlalu panjang.');

        $holidays = DB::table('holidays')->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('date')->map(fn ($x) => substr((string) $x, 0, 10))->flip();
        $off = fn (Carbon $c) => $c->isWeekend() || isset($holidays[$c->toDateString()]);
        abort_if($off($start) || $off($end), 422, 'Cuti tidak bisa diajukan di hari libur (Sabtu, Minggu, atau libur nasional). Pilih hari kerja.');

        $days = 0;
        for ($c = $start->copy(); $c->lte($end); $c->addDay()) {
            if (!$off($c)) {
                $days++;
            }
        }
        abort_if($days === 0, 422, 'Rentang tanggal ini tidak berisi hari kerja.');

        // Tidak boleh tumpang tindih dengan pengajuan cuti lain yang masih berlaku (menunggu atau sudah disetujui)
        $mine = DB::table('records')->where(['collection' => 'leaves', 'owner_email' => $owner])
            ->where('id', '!=', (string) ($d['id'] ?? ''))->get(['data']);
        foreach ($mine as $r) {
            $o = json_decode($r->data, true) ?: [];
            if (in_array($o['status'] ?? '', ['Rejected', 'Cancelled'], true)) continue;
            [$os, $oe] = self::range($o, $tz);
            if ($os && $oe && $start->lte($oe) && $end->gte($os)) {
                abort(422, 'Anda sudah punya pengajuan cuti pada tanggal ' . $os->format('d M Y')
                    . ($os->eq($oe) ? '' : ' – ' . $oe->format('d M Y')) . '. Pilih tanggal lain atau batalkan pengajuan sebelumnya.');
            }
        }

        if (preg_match('/tahunan|annual/i', $type)) {
            $s = AppSettings::all();
            $notice = (int) $s['leaveNoticeDays'];
            abort_if($today->diffInDays($start, false) < $notice, 422,
                "Cuti tahunan harus diajukan minimal H-{$notice} (paling cepat mulai " . $today->copy()->addDays($notice)->format('d M Y') . ').');
            $max = (int) $s['maxLeavePerRequest'];
            abort_if($days > $max, 422, "Cuti tahunan maksimal {$max} hari per pengajuan.");
            $employee = Employee::whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$owner]))->first();
            if ($employee) {
                // Kuota tahun tanggal mulai cuti (cuti Januari tahun depan memakai kuota tahun depan)
                $asOf = $start->year > $today->year ? $start->copy()->startOfYear() : $today;
                $remaining = LeaveBalance::compute($employee, $asOf)['remaining'];
                abort_if($days > $remaining, 422, "Sisa kuota cuti tahunan tidak cukup ({$remaining} hari tersedia, diajukan {$days} hari).");
            }
        }

        $d['days'] = $days;
        $d['startDate'] = $start->toDateString();
        $d['endDate'] = $end->toDateString();

        return $d;
    }

    /** Rentang dari startDate/endDate (Y-m-d), atau dari teks periode "19 Nov 2026 — 21 Nov 2026" (klien lama). */
    private static function range(array $d, string $tz): array
    {
        $iso = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::createFromFormat('Y-m-d', $v, $tz)->startOfDay() : null;
        $start = $iso($d['startDate'] ?? null);
        $end = $iso($d['endDate'] ?? null);
        if ((!$start || !$end) && preg_match_all('/(\d{1,2})\s+([A-Za-z]{3})[a-z]*\s+(\d{4})/', (string) ($d['period'] ?? ''), $m, PREG_SET_ORDER)) {
            $parse = function ($x) use ($tz) {
                try {
                    return Carbon::createFromFormat('j M Y', "{$x[1]} " . ucfirst(strtolower($x[2])) . " {$x[3]}", $tz)->startOfDay();
                } catch (\Throwable) {
                    return null;
                }
            };
            $start = $start ?: $parse($m[0]);
            $end = $end ?: $parse($m[count($m) - 1]);
        }

        return [$start, $end];
    }
}
