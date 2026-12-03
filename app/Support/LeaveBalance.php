<?php

namespace App\Support;

use App\Models\CollectiveLeave;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hitung kuota dan sisa cuti tahunan seorang karyawan. Aturannya sama persis dengan frontend
 * (utils/hrData.js leaveSummary + utils/prorateLeave.js), supaya angka di BE (reset 1 Januari,
 * pengingat Desember) selalu sama dengan yang dilihat karyawan di aplikasi:
 *  - kuota dasar dari pengaturan (defaultLeaveQuota), atau kuota khusus HR (leaveConfig.quota);
 *  - prorata hanya di tahun masuk, bertahap (bulan masuk tidak dapat; tiap awal bulan sesudahnya +prorateDaysPerMonth, sampai November); mulai 1 Januari berikutnya hak penuh;
 *  - ditambah penyesuaian manual HR yang berlaku di tahun tersebut;
 *  - terpakai = cuti tahunan yang sudah ACC final di tahun tersebut, ditambah cuti bersama (tidak melebihi kuota);
 *  - sisa = kuota - terpakai - pengajuan cuti tahunan yang masih menunggu (dipesan sejak diajukan; kembali bila ditolak/dibatalkan).
 */
class LeaveBalance
{
    public static function compute(Employee $employee, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?: now(config('hris.timezone')))->copy()->startOfDay();
        $year = $asOf->year;
        $s = AppSettings::all();

        $email = strtolower((string) optional($employee->user()->first())->email);
        $meta = $email ? DB::table('records')->where(['collection' => 'employeeMeta', 'id' => $email])->value('data') : null;
        $cfg = $meta ? (json_decode($meta, true)['leaveConfig'] ?? []) : [];

        $base = (int) $s['defaultLeaveQuota'];
        $custom = (int) ($cfg['quota'] ?? 0) > 0 ? (int) $cfg['quota'] : null;
        $join = $employee->join_date ? Carbon::parse($employee->join_date)->startOfDay() : null;

        // hak dasar: prorata hanya di tahun masuk
        $isProrated = false;
        $entitlement = $custom ?: $base;
        if (!$custom && $join && ($s['prorateByJoinDate'] ?? true) && $asOf->year <= $join->year) {
            $isProrated = true;
            // Bertahap: bulan masuk tidak dapat; tiap awal bulan sesudahnya +prorateDaysPerMonth, sampai bulan prorateEndMonth
            $nowMonth = $asOf->lt($join) ? $join->month : $asOf->month;
            $eligible = max(min($nowMonth, (int) $s['prorateEndMonth']) - $join->month, 0);
            $entitlement = min($eligible * (int) $s['prorateDaysPerMonth'], $base);
        }

        // penyesuaian manual HR (hanya tahun berjalan)
        $adjustment = 0;
        foreach ($cfg['adjustments'] ?? [] as $a) {
            $y = (int) ($a['year'] ?? 0);
            if (!$y && preg_match('/(\d{4})/', (string) ($a['at'] ?? ''), $m)) {
                $y = (int) $m[1];
            }
            if (($y ?: $year) === $year) {
                $adjustment += (int) ($a['days'] ?? 0);
            }
        }
        $quota = max($entitlement + $adjustment, 0);

        // terpakai: cuti tahunan ACC final tahun ini
        $used = 0;
        $pending = 0;
        if ($email) {
            foreach (DB::table('records')->where(['collection' => 'leaves', 'owner_email' => $email])->pluck('data') as $json) {
                $l = json_decode($json, true) ?: [];
                $st = (string) ($l['status'] ?? '');
                $isPending = $st === 'Pending' || $st === 'Approved (Pending HR Final)';
                if ($st !== 'ACC HR Final' && !$isPending) {
                    continue;
                }
                if (!preg_match('/tahunan|annual/i', (string) ($l['leaveType'] ?? $l['type'] ?? ''))) {
                    continue;
                }
                $ly = preg_match('/(\d{1,2})\s+([A-Za-z]{3,9})\s+(\d{4})/', (string) ($l['period'] ?? ''), $m) ? (int) $m[3] : null;
                if ($ly === null || $ly === $year) {
                    if ($isPending) {
                        $pending += (int) ($l['days'] ?? 0);
                    } else {
                        $used += (int) ($l['days'] ?? 0);
                    }
                }
            }
        }

        // cuti bersama (memotong kuota bila aktif; HR bisa mengecualikan per karyawan)
        $deduct = is_bool($cfg['deductCollective'] ?? null) ? $cfg['deductCollective'] : (bool) ($s['deductCollectiveLeave'] ?? true);
        $collective = 0;
        if ($deduct) {
            // Cuti bersama dari tabel holidays (dikelola HR/Admin), hanya yang jatuh di hari kerja
            $q = DB::table('holidays')->where('type', 'cuti-bersama')->whereYear('date', $year)->get()
                ->map(fn ($h) => (object) ['date' => Carbon::parse($h->date)->startOfDay()])
                ->filter(fn ($c) => $c->date->isWeekday());
            if ($isProrated && $join) {
                // Prorata bertahap: hanya cuti bersama sejak tanggal masuk dan yang sudah lewat
                $q = $q->filter(fn ($c) => $c->date->gte($join) && $c->date->lte($asOf));
            }
            $collective = min($q->count(), max($quota - $used, 0));
        }

        return [
            'year' => $year,
            'quota' => $quota,
            'used' => $used + $collective,
            'collective' => $collective,
            'adjustment' => $adjustment,
            'pending' => $pending,
            'prorated' => $isProrated,
            'remaining' => max($quota - $used - $collective - $pending, 0),
        ];
    }

    // Isi kolom employees.sisa_cuti dengan sisa cuti hasil hitungan di atas
    public static function syncColumn(Employee $employee): int
    {
        $remaining = self::compute($employee)['remaining'];
        // Bandingkan dengan nilai di database (objek yang baru dibuat belum memuat nilai bawaan kolom, mis. 12)
        $stored = DB::table('employees')->where('id', $employee->id)->value('sisa_cuti');
        if ($stored === null || (int) $stored !== $remaining) {
            DB::table('employees')->where('id', $employee->id)->update(['sisa_cuti' => $remaining]);
        }
        // Kolom cuti.sisa_hari (salinan sisa cuti karyawan di tiap pengajuan) ikut disamakan
        DB::table('cuti')->where('id_karyawan', $employee->id)->where('sisa_hari', '!=', $remaining)->update(['sisa_hari' => $remaining]);

        return $remaining;
    }

    public static function syncByEmail(?string $email): void
    {
        if (!$email) {
            return;
        }
        $employee = Employee::whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [strtolower($email)]))->first();
        if ($employee) {
            self::syncColumn($employee);
        }
    }

    public static function syncAll(): int
    {
        $n = 0;
        Employee::query()->orderBy('id')->chunkById(100, function ($employees) use (&$n) {
            foreach ($employees as $e) {
                self::syncColumn($e);
                $n++;
            }
        });

        return $n;
    }
}
