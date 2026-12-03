<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Carbon\Carbon;

// Batas tenor pinjaman per karyawan
class LoanTenor
{
    /** @return array{max:int, settingMax:int, contractType:?string, contractEnd:?string, limitedByContract:bool} */
    public static function limitFor(?Employee $employee, ?Carbon $now = null): array
    {
        $s = AppSettings::all();
        $settingMax = max(1, min((int) $s['maxLoanTenor'], 36));
        $now = ($now ?: now(config('hris.timezone')))->copy()->startOfDay();

        $contract = $employee
            ? $employee->contracts()->where('is_hidden', false)->orderByDesc('end_date')->first()
            : null;

        if (!$contract || strtoupper((string) $contract->contract_type) === 'PKWTT') {
            return ['max' => $settingMax, 'settingMax' => $settingMax, 'contractType' => $contract->contract_type ?? null,
                'contractEnd' => null, 'limitedByContract' => false];
        }

        $end = Carbon::parse($contract->end_date, config('hris.timezone'))->startOfDay();
        $day = min(max((int) $s['payrollDay'], 1), 28);
        $remaining = 0;
        $pay = $now->copy()->startOfMonth()->addMonthNoOverflow()->day($day);
        while ($pay->lte($end) && $remaining < $settingMax) {
            $remaining++;
            $pay = $pay->copy()->startOfMonth()->addMonthNoOverflow()->day($day);
        }

        return ['max' => min($remaining, $settingMax), 'settingMax' => $settingMax, 'contractType' => $contract->contract_type,
            'contractEnd' => $end->toDateString(), 'limitedByContract' => $remaining < $settingMax];
    }

    public static function limitForEmail(string $email): array
    {
        $user = User::where('email', $email)->first() ?: User::whereRaw('lower(email) = ?', [strtolower($email)])->first();

        return self::limitFor($user ? $user->employee : null);
    }

    /** Pesan error bila tenor tidak sesuai; null bila boleh. */
    public static function violation($tenor, array $limit): ?string
    {
        if (!is_numeric($tenor) || (int) $tenor != $tenor || (int) $tenor < 1) {
            return 'Tenor harus bilangan bulat minimal 1 bulan.';
        }
        if ($limit['max'] < 1) {
            return 'Sisa masa kontrak tidak cukup untuk mencicil pinjaman (kontrak berakhir ' . $limit['contractEnd'] . ').';
        }
        if ((int) $tenor > $limit['max']) {
            return $limit['limitedByContract']
                ? "Tenor maksimal {$limit['max']} bulan karena kontrak berakhir {$limit['contractEnd']}."
                : "Tenor maksimal {$limit['max']} bulan.";
        }

        return null;
    }
}
