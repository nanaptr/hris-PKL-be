<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Pengecekan ringan "apakah ada yang berubah" untuk frontend
class SyncController extends Controller
{
    public function state(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user->role();
        $email = strtolower((string) $user->email);

        $records = function (string $collection) use ($role, $email) {
            $readAll = $collection === 'salaries'
                ? $role === 'hr'
                : ($collection === 'notificationState' ? false : $role !== 'karyawan');
            $q = DB::table('records')->where('collection', $collection);
            if (!$readAll) {
                $q->where('owner_email', $email);
            }

            return [$q->count(), (string) $q->max('updated_at')];
        };

        $employee = $user->employee()->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'holidays' => [DB::table('holidays')->count(), (string) DB::table('holidays')->max('updated_at')],
                // Hak akses (rbacModules) ikut dihitung dari isinya, supaya perubahan beruntun dalam satu detik dan reset tetap terdeteksi
                'settings' => [(string) DB::table('app_settings')->max('updated_at'), md5((string) DB::table('app_settings')->where('key', 'rbacModules')->value('value'))],
                'employees' => [Employee::count(), (string) Employee::max('updated_at')],
                'meta' => $records('employeeMeta'),
                'salaries' => $records('salaries'),
                'leaves' => $records('leaves'),
                'loans' => $records('loans'),
                'attendance' => $records('attendance'),
                'overtime' => $records('overtime'),
                // Payroll hanya relevan untuk HR/Finance/Admin; peran lain tidak perlu memantau
                'payroll' => $role === 'karyawan' ? null : [
                    DB::table('payrolls')->count(), (string) DB::table('payrolls')->max('updated_at'),
                    DB::table('payroll_items')->count(), (string) DB::table('payroll_items')->max('updated_at'),
                ],
                // Posisi/divisi (peran) + profil sendiri (nama, telepon, foto) agar perubahan dari perangkat lain ikut terbaca
                'me' => [$employee?->position_id, $employee?->division_id],
                'profile' => [$employee?->name, $employee?->phone_number, md5((string) $employee?->photo_url)],
                'notif' => $records('notificationState'),
            ],
        ]);
    }
}
