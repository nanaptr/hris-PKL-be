<?php

namespace App\Http\Controllers;

use App\Support\AppSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    // Semua pengguna login membaca pengaturan (radius, jam masuk, kuota) dari sini.
    public function show(): JsonResponse
    {
        return response()->json(['status' => 'success', 'data' => AppSettings::all()]);
    }

    // Jam kerja (jam masuk & jam pulang) boleh diatur HR maupun Admin; pengaturan lain hanya Admin.
    public function workHours(Request $request): JsonResponse
    {
        $rules = AppSettings::rules();
        $data = $request->validate([
            'workStartTime' => array_merge(['required'], array_diff($rules['workStartTime'], ['sometimes'])),
            'workEndTime' => array_merge(['required'], array_diff($rules['workEndTime'], ['sometimes'])),
        ]);
        $data = array_map(fn ($t) => str_pad(str_replace('.', ':', $t), 5, '0', STR_PAD_LEFT), $data);
        $err = AppSettings::workHoursError($data);
        abort_if($err !== null, 422, $err ?? '');

        $saved = AppSettings::update($data);

        return response()->json(['status' => 'success', 'message' => 'Jam kerja disimpan.', 'data' => $saved]);
    }

    // Hanya Admin yang boleh mengubah.
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(AppSettings::rules());
        $err = AppSettings::workHoursError($data);
        abort_if($err !== null, 422, $err ?? '');

        $saved = AppSettings::update($data);

        // Tanggal gajian berubah: draft payroll langsung ikut (yang sudah disetujui/dibayar tetap terkunci)
        if (array_key_exists('payrollDay', $data)) {
            $day = min(max((int) $saved['payrollDay'], 1), 28);
            foreach (\Illuminate\Support\Facades\DB::table('payrolls')->where('status', 'draft')->get(['id', 'period']) as $p) {
                \Illuminate\Support\Facades\DB::table('payrolls')->where('id', $p->id)->update([
                    'pay_date' => \Carbon\Carbon::createFromFormat('Y-m-d', $p->period . '-01')->day($day)->toDateString(),
                ]);
            }
        }

        // Tanggal gajian / potong otomatis berubah: jadwal cicilan pinjaman aktif langsung disesuaikan
        if (array_key_exists('payrollDay', $data) || array_key_exists('autoPayrollDeduction', $data)) {
            try {
                \Illuminate\Support\Facades\Artisan::call('loans:process-payroll');
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaturan disimpan.',
            'data' => $saved,
        ]);
    }
}
