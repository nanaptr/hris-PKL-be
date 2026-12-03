<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan sistem yang diatur Admin (jam masuk, radius, kuota cuti, dst.) disimpan di tabel
 * app_settings. Nama kunci sama dengan yang dipakai frontend. Nilai bawaan ada di DEFAULTS;
 * nilai dari DB menimpa config('hris.*') saat boot, jadi seluruh kode BE otomatis membaca dari DB.
 */
class AppSettings
{
    private const CACHE_KEY = 'app_settings.all';

    /** Aturan presensi tetap (tidak bisa diubah Admin): selalu memakai nilai DEFAULTS. */
    public const LOCKED = ['requireSelfiePhoto', 'outsideRadiusRule', 'earlyClockOutRule', 'loanWorkflow'];

    public const DEFAULTS = [
        'companyName' => 'PT Sinergi Digital Teknologi',
        'officeAddress' => 'Kebayoran Square Business Park, Jl. Boulevard Bintaro Jaya No.C03, Pd. Jaya, Kec. Pd. Aren, Kota Tangerang Selatan, Banten 15222',
        'officeLat' => -6.273213,
        'officeLng' => 106.7132448,
        'workRadius' => 50,
        'workStartTime' => '08:30',
        'workEndTime' => '17:30',
        'workingDuration' => 9,             // turunan: jam pulang - jam masuk (lihat all()), tidak disimpan terpisah
        'lateWarningLimit' => 3,
        'earlyClockOutRule' => 'Require reason',
        'outsideRadiusRule' => 'Require reason',
        'allowOutsideRadius' => true,
        'requireSelfiePhoto' => true,
        'defaultLeaveQuota' => 14,
        'maxLeavePerRequest' => 3,
        'leaveNoticeDays' => 5,
        'deductCollectiveLeave' => true,
        'requireLeaveApproval' => true,
        'allowLeaveCarryOver' => false,
        'prorateByJoinDate' => true,
        'prorateDaysPerMonth' => 1,
        'prorateEndMonth' => 11, // prorata dihitung sampai bulan ini (1-12; 11 = November)
        'payrollDay' => 25,
        'maxLoanMultiplier' => 1, // batas pinjaman = kelipatan gaji bulanan
        'maxLoanTenor' => 12,
        'loanWorkflow' => '2-Stage (HR -> Finance)',
        'autoPayrollDeduction' => true,
        // Kebijakan penggajian (dipakai PayrollService)
        'payrollDraftLeadDays' => 5,        // draft payroll muncul otomatis sekian hari sebelum tanggal gajian
        'payrollWorkDays' => 22,            // pembagi potongan alpa: gaji pokok / hari kerja sebulan
        'payrollAbsentDeduction' => true,   // potong gaji untuk hari kerja tanpa absen/cuti
        'payrollBpjsKesRate' => 1,          // % BPJS Kesehatan (porsi karyawan)
        'payrollBpjsKesCap' => 12000000,    // batas upah BPJS Kesehatan
        'payrollJhtRate' => 2,              // % JHT (porsi karyawan)
        'payrollJpRate' => 1,               // % JP (porsi karyawan)
        'payrollJpCap' => 10547400,         // batas upah JP
        'payrollPph21Enabled' => true,      // hitung PPh 21 dengan tarif TER
    ];

    /** Aturan validasi untuk PUT /settings (hanya kunci yang dikenal yang diterima). */
    public static function rules(): array
    {
        return [
            'companyName' => ['sometimes', 'string', 'max:150'],
            'officeAddress' => ['sometimes', 'string', 'max:500'],
            'officeLat' => ['sometimes', 'numeric', 'between:-90,90'],
            'officeLng' => ['sometimes', 'numeric', 'between:-180,180'],
            'workRadius' => ['sometimes', 'integer', 'min:1', 'max:5000'],
            'workStartTime' => ['sometimes', 'regex:/^([01]?\d|2[0-3])[:.][0-5]\d$/'],
            'workEndTime' => ['sometimes', 'regex:/^([01]?\d|2[0-3])[:.][0-5]\d$/'],
            'workingDuration' => ['sometimes', 'numeric', 'min:1', 'max:24'],
            'lateWarningLimit' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'earlyClockOutRule' => ['sometimes', 'in:Require reason'], // tetap: pulang awal wajib alasan
            'outsideRadiusRule' => ['sometimes', 'in:Require reason'], // tetap: di luar radius wajib alasan
            'allowOutsideRadius' => ['sometimes', 'boolean'],
            'requireSelfiePhoto' => ['sometimes', 'accepted'], // tetap: Clock In wajib foto selfie live
            'defaultLeaveQuota' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'maxLeavePerRequest' => ['sometimes', 'integer', 'min:1', 'max:30'],
            'leaveNoticeDays' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'deductCollectiveLeave' => ['sometimes', 'boolean'],
            'requireLeaveApproval' => ['sometimes', 'boolean'],
            'allowLeaveCarryOver' => ['sometimes', 'boolean'],
            'prorateByJoinDate' => ['sometimes', 'boolean'],
            'prorateDaysPerMonth' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'prorateEndMonth' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'payrollDay' => ['sometimes', 'integer', 'min:1', 'max:28'],
            'maxLoanMultiplier' => ['sometimes', 'numeric', 'min:0.5', 'max:24'],
            'maxLoanTenor' => ['sometimes', 'integer', 'min:1', 'max:36'],
            'loanWorkflow' => ['sometimes', 'in:2-Stage (HR -> Finance)'], // alur pinjaman selalu 2 tahap
            'autoPayrollDeduction' => ['sometimes', 'boolean'],
            'payrollDraftLeadDays' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'payrollWorkDays' => ['sometimes', 'integer', 'min:15', 'max:31'],
            'payrollAbsentDeduction' => ['sometimes', 'boolean'],
            'payrollBpjsKesRate' => ['sometimes', 'numeric', 'min:0', 'max:10'],
            'payrollBpjsKesCap' => ['sometimes', 'integer', 'min:0'],
            'payrollJhtRate' => ['sometimes', 'numeric', 'min:0', 'max:10'],
            'payrollJpRate' => ['sometimes', 'numeric', 'min:0', 'max:10'],
            'payrollJpCap' => ['sometimes', 'integer', 'min:0'],
            'payrollPph21Enabled' => ['sometimes', 'boolean'],
        ];
    }

    private static function tableReady(): bool
    {
        try {
            return Schema::hasTable('app_settings');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function all(): array
    {
        if (!self::tableReady()) {
            return self::DEFAULTS;
        }

        $stored = Cache::rememberForever(self::CACHE_KEY, function () {
            return DB::table('app_settings')->get()->mapWithKeys(
                fn ($row) => [$row->key => json_decode($row->value, true)]
            )->all();
        });

        $all = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        foreach (self::LOCKED as $k) {
            $all[$k] = self::DEFAULTS[$k];
        }
        // Jam kerja = jam masuk s/d jam pulang; durasinya selalu mengikuti keduanya
        $span = self::minutesOf($all['workEndTime']) - self::minutesOf($all['workStartTime']);
        if ($span > 0) {
            $all['workingDuration'] = round($span / 60, 2);
        }

        return $all;
    }

    /** Kunci jam kerja yang boleh diatur HR (selain Admin). */
    public const WORK_HOUR_KEYS = ['workStartTime', 'workEndTime'];

    /** Pesan error bila jam pulang tidak setelah jam masuk (dicek pada gabungan nilai lama + baru). */
    public static function workHoursError(array $values): ?string
    {
        $merged = array_merge(self::all(), array_intersect_key($values, array_flip(self::WORK_HOUR_KEYS)));

        return self::minutesOf($merged['workEndTime']) > self::minutesOf($merged['workStartTime'])
            ? null
            : 'Jam pulang harus setelah jam masuk.';
    }

    public static function minutesOf($t): int
    {
        [$h, $m] = array_map('intval', explode(':', str_replace('.', ':', (string) $t)) + [0, 0]);

        return $h * 60 + $m;
    }

    public static function update(array $values): array
    {
        $values = array_intersect_key($values, self::DEFAULTS);
        unset($values['workingDuration']); // turunan dari jam masuk/pulang
        foreach ($values as $key => $value) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value), 'updated_at' => now(), 'created_at' => now()]
            );
        }
        Cache::forget(self::CACHE_KEY);
        self::applyToConfig();

        // Pengaturan yang memengaruhi sisa cuti berubah: perbarui kolom employees.sisa_cuti semua karyawan
        if (array_intersect(array_keys($values), ['defaultLeaveQuota', 'prorateByJoinDate', 'prorateDaysPerMonth', 'prorateEndMonth', 'deductCollectiveLeave'])) {
            try { LeaveBalance::syncAll(); } catch (\Throwable $e) { \Log::warning('Sinkron sisa cuti gagal: ' . $e->getMessage()); }
        }

        return self::all();
    }

    /** Timpa config('hris.*') dengan nilai dari DB supaya kode lama ikut membaca pengaturan terbaru. */
    public static function applyToConfig(): void
    {
        $s = self::all();
        $hm = fn ($t) => str_replace('.', ':', (string) $t);
        $start = $hm($s['workStartTime']);
        $start = strlen($start) === 4 ? '0' . $start : $start;

        config([
            'hris.office.latitude' => (float) $s['officeLat'],
            'hris.office.longitude' => (float) $s['officeLng'],
            'hris.office.radius_meters' => (int) $s['workRadius'],
            // Terlambat bila lewat menit jam masuk (08:30 -> baru terlambat setelah 08:30:59)
            'hris.attendance.late_after' => $start . ':59',
            'hris.attendance.min_work_hours' => (float) $s['workingDuration'],
            'hris.attendance.overtime_after' => $hm($s['workEndTime']),
            // Pulang awal = Clock Out sebelum jam pulang
            'hris.attendance.end_time' => str_pad($hm($s['workEndTime']), 5, '0', STR_PAD_LEFT),
            'hris.attendance.start_time' => $start,
            'hris.attendance.warning_threshold' => (int) $s['lateWarningLimit'],
            'hris.leave.annual_quota' => (int) $s['defaultLeaveQuota'],
            'hris.leave.max_days_per_request' => (int) $s['maxLeavePerRequest'],
            'hris.leave.min_notice_workdays' => (int) $s['leaveNoticeDays'],
            'hris.loan.tenors' => range(1, (int) $s['maxLoanTenor']),
            'hris.loan.workflow' => $s['loanWorkflow'],
            'hris.payroll_day' => (int) $s['payrollDay'],
        ]);
    }
}
