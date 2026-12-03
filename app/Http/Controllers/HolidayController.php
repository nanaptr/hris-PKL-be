<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Libur nasional dan cuti bersama yang dipakai untuk menghitung hari kerja cuti dan potongan kuota
class HolidayController extends Controller
{
    private const TYPES = ['nasional', 'cuti-bersama'];

    public function index(): JsonResponse
    {
        $rows = DB::table('holidays')->orderBy('date')->get(['date', 'name', 'type']);
        $syncedAt = DB::table('holidays')->max('updated_at');

        return response()->json(['status' => 'success', 'data' => $rows, 'synced_at' => $syncedAt ? substr((string) $syncedAt, 0, 10) : null]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'name' => 'required|string|max:150',
            'type' => 'required|in:' . implode(',', self::TYPES),
        ]);

        DB::table('records')->where(['collection' => 'holidayExclusions', 'id' => $d['date']])->delete(); // ditambah manual: cabut pengecualian
        DB::table('holidays')->updateOrInsert(
            ['date' => $d['date']],
            ['name' => $d['name'], 'type' => $d['type'], 'updated_at' => now(), 'created_at' => now()]
        );
        $this->mirrorCollective($d['date'], $d['name'], $d['type']);
        $this->resyncBalances();

        \App\Support\AbsentMarker::safeReconcile(); // hari yang jadi libur tidak lagi Alfa
        return response()->json(['status' => 'success', 'message' => 'Hari libur disimpan.']);
    }

    public function destroy(string $date): JsonResponse
    {
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date), 422, 'Format tanggal harus YYYY-MM-DD.');
        DB::table('holidays')->where('date', $date)->delete();
        DB::table('collective_leaves')->where('date', $date)->delete();
        // Catat supaya sinkron Google berikutnya tidak menambahkannya lagi
        DB::table('records')->updateOrInsert(
            ['collection' => 'holidayExclusions', 'id' => $date],
            ['owner_email' => null, 'data' => json_encode(['id' => $date]), 'updated_by' => request()->user()->id, 'created_at' => now(), 'updated_at' => now()]
        );

        $this->resyncBalances();

        \App\Support\AbsentMarker::safeReconcile(); // hari kerja lagi: tanpa absen/cuti jadi Alfa
        return response()->json(['status' => 'success', 'message' => 'Hari libur dihapus.']);
    }

    public function syncGoogle(): JsonResponse
    {
        try {
            $r = \App\Support\GoogleHolidays::sync();
            if (!empty($r['added'])) {
                $this->resyncBalances();
            }

            \App\Support\AbsentMarker::safeReconcile();
            return response()->json(['status' => 'success', 'data' => $r]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 502);
        }
    }

    // Cuti bersama berubah: sisa cuti semua karyawan ikut berubah
    private function resyncBalances(): void
    {
        try {
            \App\Support\LeaveBalance::syncAll();
        } catch (\Throwable $e) {
            \Log::warning('Sinkron sisa cuti gagal: ' . $e->getMessage());
        }
    }

    // Tabel collective_leaves dijaga searah dengan daftar libur
    private function mirrorCollective(string $date, string $name, string $type): void
    {
        if ($type === 'cuti-bersama') {
            \App\Models\CollectiveLeave::firstOrCreate(['date' => $date], ['name' => $name]);
        } else {
            DB::table('collective_leaves')->where('date', $date)->delete();
        }
    }
}
