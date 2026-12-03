<?php

namespace App\Http\Controllers;


use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Penyimpanan record untuk frontend (cuti, pinjaman, meta karyawan)
class RecordController extends Controller
{
    // koleksi => role selain pemilik yang boleh MENULIS
    private const COLLECTIONS = [
        // cuti diproses atasan/PM (tahap 1) dan HR (final); pinjaman diverifikasi HR lalu disetujui Finance
        'leaves' => ['atasan', 'hr', 'c_level'],
        'loans' => ['hr', 'finance'],
        'employeeMeta' => ['hr', 'admin'],
        'salaries' => ['hr'],
        'attendance' => ['hr'],
        'overtime' => ['atasan', 'c_level', 'hr'], // pengajuan lembur: penyetuju
        'notificationState' => [], // status baca notifikasi: hanya pemilik
    ];

    // koleksi yang membatasi siapa saja yang boleh MEMBACA semua record (selain itu: pemilik saja)
    private const READ_ALL = [
        'salaries' => ['hr'], // nominal gaji hanya terbaca HR (dan pemilik datanya sendiri)
        // pinjaman: HR & Finance (alur), Admin & C-level (dasbor/laporan); atasan/PM tidak punya menu pinjaman
        'loans' => ['hr', 'finance', 'admin', 'c_level'],
        // cuti: HR, Admin, C-level semua; atasan/PM hanya timnya (lihat index), selain itu milik sendiri
        'leaves' => ['hr', 'admin', 'c_level'],
        'notificationState' => [], // status baca notifikasi hanya terbaca pemiliknya
    ];

    // koleksi yang boleh dibuat/dibatalkan oleh pemiliknya sendiri
    private const OWNER_WRITABLE = ['leaves', 'loans', 'attendance', 'overtime', 'notificationState'];

    // koleksi yang statusnya tidak boleh diubah pemilik setelah dibuat (alur persetujuan)
    private const APPROVAL_FLOW = ['leaves', 'loans'];

    private function guard(string $collection): void
    {
        abort_unless(array_key_exists($collection, self::COLLECTIONS), 404, 'Koleksi tidak dikenal.');
    }

    private function email(Request $request): string
    {
        return strtolower((string) $request->user()->email);
    }

    private function privileged(Request $request): bool
    {
        return $request->user()->role() !== 'karyawan';
    }

    public function index(Request $request, string $collection): JsonResponse
    {
        $this->guard($collection);
        $q = DB::table('records')->where('collection', $collection);
        $role = $request->user()->role();
        $canReadAll = array_key_exists($collection, self::READ_ALL)
            ? in_array($role, self::READ_ALL[$collection], true)
            : $this->privileged($request);
        $teamScope = null;
        if (!$canReadAll && $collection === 'leaves' && $role === 'atasan') {
            // Atasan/PM: cuti timnya (satu departemen / bawahan lewat rantai atasan) dan yang dialamatkan kepadanya
            $teamScope = \App\Support\AccessScope::teamEmails($request->user());
        } elseif (!$canReadAll) {
            $q->where('owner_email', $this->email($request));
        }

        // Pemuatan bertahap: hanya record yang berubah sejak waktu server terakhir (mengurangi muatan, mis. foto absensi)
        $ids = null;
        if ($since = $request->query('since')) {
            $ids = $teamScope === null ? (clone $q)->pluck('id')->map(fn ($v) => (string) $v)->values() : null;
            $q->where('updated_at', '>', $since);
        }

        // Meta karyawan: jabatan yang berupa nama peran baku (Staff, Finance, HR, ...) disamakan dengan posisi di database
        $assign = [];
        if ($collection === 'employeeMeta') {
            foreach (DB::table('employees')
                ->join('users', 'users.id', '=', 'employees.user_id')
                ->leftJoin('positions', 'positions.id', '=', 'employees.position_id')
                ->get(['users.email', 'positions.name as position']) as $a) {
                $assign[strtolower($a->email)] = $a->position;
            }
        }

        $result = $q->orderByDesc('updated_at')->get();
        if ($teamScope !== null) {
            $me = $this->email($request);
            $result = $result->filter(function ($r) use ($teamScope, $me) {
                if (in_array(strtolower((string) $r->owner_email), $teamScope, true)) return true;
                $to = (array) ((json_decode($r->data, true) ?: [])['approverEmails'] ?? []);
                return in_array($me, array_map(fn ($e) => strtolower(trim((string) $e)), $to), true);
            })->values();
        }
        $rows = $result->map(function ($r) use ($collection, $assign) {
            $d = $collection === 'attendance'
                ? \App\Support\PhotoCrypt::decrypt(json_decode($r->data, true) ?: [])
                : (json_decode($r->data, true) ?: []);
            if ($collection === 'employeeMeta') {
                $dbPos = $assign[strtolower((string) ($d['email'] ?? ''))] ?? null;
                $baku = ['staff', 'employee', 'finance', 'hr', 'admin', 'it administrator', 'project manager', 'product manager', 'head operational', 'head marketing', 'manager', 'pm'];
                if ($dbPos && in_array(strtolower(trim((string) ($d['position'] ?? ''))), $baku, true)) {
                    $d['position'] = $dbPos;
                }
            }
            $d['_updatedAt'] = $r->updated_at;
            return $d;
        });

        $out = ['status' => 'success', 'data' => $rows, 'server_time' => now()->toDateTimeString()];
        if ($ids !== null) {
            $out['ids'] = $ids;
        }

        return response()->json($out);
    }

    public function upsert(Request $request, string $collection, string $id): JsonResponse
    {
        $this->guard($collection);
        $data = $request->validate(['data' => 'required|array'])['data'];
        $data['id'] = $id;
        $owner = strtolower((string) ($data['email'] ?? ''));

        $existing = DB::table('records')->where(['collection' => $collection, 'id' => $id])->first();
        $me = $this->email($request);
        $role = $request->user()->role();

        // Penanda lupa Clock Out yang dibuat browser untuk catatan orang lain
        $recordOwner = $existing ? strtolower((string) $existing->owner_email) : $owner;
        if ($collection === 'attendance' && $recordOwner !== $me && \App\Support\AttendanceGuard::isAutoMark($data)) {
            // Isinya diabaikan, tapi catatan lama yang memang masih terbuka ditutup server (durasi sampai jam pulang)
            if ($existing) {
                \App\Support\ForgotClockOut::run($id);
            }
            return response()->json(['status' => 'success', 'ignored' => true]);
        }

        // Catatan Alfa dibuat dan dihapus sistem
        if ($collection === 'attendance' && $existing && $recordOwner === $me
            && \App\Support\AbsentMarker::isSystemAbsent(json_decode($existing->data, true) ?: [])) {
            return response()->json(['status' => 'success', 'ignored' => true]);
        }

        $privilegedWriter = in_array($role, self::COLLECTIONS[$collection], true);
        // Koleksi di luar OWNER_WRITABLE (mis. meta karyawan) hanya boleh ditulis role yang berhak
        abort_unless($privilegedWriter || in_array($collection, self::OWNER_WRITABLE, true), 403, 'Tidak diizinkan.');
        $existingOwner = $existing ? strtolower((string) $existing->owner_email) : null;

        if (in_array($collection, self::APPROVAL_FLOW, true)) {
            // Alur persetujuan cuti & pinjaman ditegakkan server
            if ($existing && $owner !== '' && $existingOwner !== $owner) {
                abort(409, 'ID pengajuan bentrok dengan data karyawan lain. Silakan ajukan ulang.');
            }
            $old = $existing ? (json_decode($existing->data, true) ?: []) : null;

            if (!$existing) {
                // Pengajuan baru hanya untuk diri sendiri, dengan status awal
                abort_unless($owner !== '' && $owner === $me, 403, 'Pengajuan hanya bisa dibuat untuk diri sendiri.');
                if ($collection === 'loans') {
                    // Tenor bebas 1 s/d batas tenor pemohon (maks. di Pengaturan, dibatasi sisa kontrak PKWT)
                    $tenorError = \App\Support\LoanTenor::violation($data['tenor'] ?? null, \App\Support\LoanTenor::limitForEmail($owner));
                    abort_if($tenorError !== null, 422, $tenorError ?? '');
                    $data = \App\Support\ApprovalGuard::newLoan($data, $request->user(), $owner);
                } else {
                    // Tanggal di hari kerja, H- dan kuota cuti tahunan, tidak tumpang tindih; jumlah hari dihitung server
                    $data = \App\Support\LeaveGuard::create($data, $owner);
                    $data = \App\Support\ApprovalGuard::newLeave($data, $request->user());
                }
            } elseif ($existingOwner === $me) {
                // Pemohon (peran apa pun) tidak bisa menyetujui atau mengubah isi pengajuannya sendiri
                if ($collection === 'leaves') {
                    // Yang boleh hanya membatalkan selama belum disetujui final; lampiran lewat /records/leaves/{id}/attachment.
                    $wantCancel = ($data['status'] ?? null) === 'Cancelled' && ($old['status'] ?? null) !== 'Cancelled';
                    $otherStatus = ($data['status'] ?? null) !== ($old['status'] ?? null) && !$wantCancel;
                    abort_if($otherStatus, 403, 'Pengajuan milik sendiri harus diproses oleh orang lain.');
                    abort_if($wantCancel && !in_array($old['status'] ?? '', ['Pending', 'Approved (Pending HR Final)'], true), 422,
                        'Pengajuan yang sudah diproses tidak bisa dibatalkan oleh pemohon. Hubungi HR.');
                    $data = $old;
                    if ($wantCancel) {
                        $data['status'] = 'Cancelled';
                        $data['cancelledAt'] = now()->toIso8601String();
                    }
                } else {
                    $data = \App\Support\ApprovalGuard::ownerLoan($data, $old, $me);
                }
            } else {
                abort_unless($privilegedWriter, 403, 'Anda hanya dapat mengubah data milik sendiri.');
                $data = $collection === 'leaves'
                    ? \App\Support\ApprovalGuard::leave($data, $old, $request->user())
                    : \App\Support\ApprovalGuard::loan($data, $old, $request->user());
            }
            $data['id'] = $id;
            $owner = $existingOwner ?? $owner;
        } elseif (!$privilegedWriter || $role === 'karyawan') {
            // Hanya pemilik; record yang sudah ada tidak boleh dipindah pemiliknya
            if ($owner !== $me || ($existing && $existingOwner !== $me)) {
                abort(403, 'Anda hanya dapat mengubah data milik sendiri.');
            }
        }

        // Batas ukuran satu record
        abort_if(strlen(json_encode($data)) > 2_000_000, 413, 'Data terlalu besar.');

        // Absensi milik sendiri: server menentukan jam Clock In/Out, radius dari GPS, dan mengunci data Clock In
        if ($collection === 'attendance' && $owner && $owner === $me) {
            abort_if($existing && strtolower((string) $existing->owner_email) !== $me, 403, 'Anda hanya dapat mengubah data milik sendiri.');
            // Satu Clock In per hari: catatan baru tidak boleh menggantikan Clock In yang sudah ada hari ini
            if (!$existing) {
                // Catatan Alfa (dibuat sistem) tidak menghalangi Clock In; catatan itu tergantikan di bawah
                $dup = DB::table('records')->where(['collection' => 'attendance', 'owner_email' => $me])
                    ->where('id', '!=', $id)->whereRaw("data->>'rawDate' = ?", [(string) ($data['rawDate'] ?? '')])
                    ->whereRaw("cast(coalesce(data->>'isSystemAbsent', 'false') as text) not in ('true', '1')")->exists();
                abort_if($dup, 422, 'Anda sudah Clock In hari ini. Langkah berikutnya adalah Clock Out.');
            }
            $old = $existing ? \App\Support\PhotoCrypt::decrypt(json_decode($existing->data, true) ?: []) : null;
            $data = \App\Support\AttendanceGuard::selfWrite($data, $old);
            $data['id'] = $id;
        } elseif ($collection === 'attendance') {
            // Koreksi HR untuk karyawan lain: wajib alasan, bukti Clock In tidak bisa diganti, dicatat di log audit
            abort_if($owner === '', 422, 'Email karyawan wajib diisi.');
            abort_if($existing && strtolower((string) $existing->owner_email) !== $owner, 422, 'Pemilik catatan absensi tidak bisa diganti.');
            $attendanceOld = $existing ? \App\Support\PhotoCrypt::decrypt(json_decode($existing->data, true) ?: []) : null;
            $data = \App\Support\AttendanceGuard::hrWrite($data, $attendanceOld, $owner, $request->user());
            $data['id'] = $id;
            $hrCorrection = true;
        }

        // Lembur: hanya lewat form lembur; isi, status, dan penyetuju ditentukan server
        if ($collection === 'overtime') {
            abort_if($owner === '', 422, 'Email karyawan wajib diisi.');
            abort_if($existing && strtolower((string) $existing->owner_email) !== $owner, 422, 'Pemilik pengajuan lembur tidak bisa diganti.');
            $data = \App\Support\OvertimeGuard::write($data, $existing ? (json_decode($existing->data, true) ?: []) : null, $owner, $request->user());
            $data['id'] = $id;
        }

        // Absensi: satu catatan per orang per hari
        if ($collection === 'attendance' && !empty($data['rawDate']) && $owner) {
            DB::table('records')
                ->where(['collection' => 'attendance', 'owner_email' => $owner])
                ->where('id', '!=', $id)
                ->whereRaw("data->>'rawDate' = ?", [(string) $data['rawDate']])
                ->delete();
        }

        // Nama pemilik selalu dari tabel employees (bukan teks dari browser)
        $data = \App\Support\RecordNames::stamp($collection, $owner, $data);

        DB::table('records')->updateOrInsert(
            ['collection' => $collection, 'id' => $id],
            [
                'owner_email' => $owner ?: null,
                'data' => json_encode($collection === 'attendance' ? \App\Support\PhotoCrypt::encrypt($data) : $data),
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ]
        );

        $this->logApproval($request, $collection, $id, $existing ? json_decode($existing->data, true) : null, $data);
        if (!empty($hrCorrection)) {
            $this->logAttendance($request, $id, $attendanceOld ? 'hr_corrected' : 'hr_created', $attendanceOld, $data);
        }
        $this->mirrorAttendance($collection, $data);
        $this->mirrorLoan($collection, $data);
        if ($collection === 'salaries') {
            try { \App\Support\PayrollService::salaryFromRecord($data); } catch (\Throwable $e) { \Log::warning('Salin gaji ke employee_salaries gagal: ' . $e->getMessage()); }
        }
        if ($collection === 'employeeMeta') {
            $this->syncAssignmentFromMeta($request, $data);
        }
        $this->syncLeaveBalance($collection, $owner ?: ($existing->owner_email ?? null));

        // Akun dinonaktifkan: sesi login yang sedang berjalan langsung diakhiri (bukan hanya ditolak saat login berikutnya)
        if ($collection === 'employeeMeta' && ($data['status'] ?? null) === 'Inactive') {
            $uid = DB::table('users')->whereRaw('lower(email) = ?', [strtolower((string) ($data['email'] ?? $id))])->value('id');
            if ($uid && $uid !== $request->user()->id) {
                DB::table('personal_access_tokens')->where(['tokenable_type' => \App\Models\User::class, 'tokenable_id' => $uid])->delete();
            }
        }
        $this->mirrorLeave($collection, $data); // setelah sisa cuti diperbarui, supaya sisa_hari benar
        // Pengajuan cuti/sakit atau status akun berubah: catatan Alfa orang itu langsung disamakan
        if (in_array($collection, ['leaves', 'employeeMeta'], true)) {
            \App\Support\AbsentMarker::safeReconcile($owner ?: ($existing->owner_email ?? ($data['email'] ?? null)));
        }

        return response()->json(['status' => 'success']);
    }

    // Cuti atau pengaturan cuti per karyawan berubah: perbarui kolom employees.sisa_cuti milik karyawan itu
    private function logApproval(Request $request, string $collection, string $id, ?array $old, array $new): void
    {
        if (!in_array($collection, ['leaves', 'loans', 'overtime'], true)) return;
        try {
            $from = $old['status'] ?? null;
            $to = $new['status'] ?? null;
            $action = null;
            if (!$old) $action = 'submitted';
            elseif ($from !== $to) $action = 'status_changed';
            elseif ($collection === 'loans' && ($old['payoffRequest']['status'] ?? null) !== ($new['payoffRequest']['status'] ?? null)) {
                $action = 'payoff_' . strtolower((string) ($new['payoffRequest']['status'] ?? 'updated'));
                $from = $old['payoffRequest']['status'] ?? null;
                $to = $new['payoffRequest']['status'] ?? null;
            }
            if (!$action) return;
            $user = $request->user();
            \App\Models\ApprovalLog::create([
                'subject_type' => ['leaves' => 'Leave', 'loans' => 'Loan', 'overtime' => 'Overtime'][$collection],
                'subject_ref' => $id,
                'action' => $action,
                'from_status' => $from,
                'to_status' => $to,
                'actor_user_id' => $user->id,
                'actor_role' => $user->role(),
                'notes' => $new['employee'] ?? ($new['email'] ?? null),
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Log persetujuan gagal: ' . $e->getMessage());
        }
    }

    // Jejak koreksi/penghapusan absensi oleh HR/Admin: siapa, kapan, alasan, dan kolom apa saja yang berubah
    private function logAttendance(Request $request, string $id, string $action, ?array $old, ?array $new): void
    {
        try {
            $user = $request->user();
            $ref = $new ?? $old ?? [];
            \App\Models\ApprovalLog::create([
                'subject_type' => 'Attendance',
                'subject_ref' => $id,
                'action' => $action,
                'from_status' => $old['status'] ?? null,
                'to_status' => $new['status'] ?? null,
                'actor_user_id' => $user->id,
                'actor_role' => $user->role(),
                'notes' => json_encode([
                    'employee' => $ref['email'] ?? null,
                    'date' => $ref['rawDate'] ?? null,
                    'reason' => $new['correctionNote'] ?? null,
                    'changes' => \App\Support\AttendanceGuard::diff($old, $new ?? []),
                ], JSON_UNESCAPED_UNICODE),
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Log absensi gagal: ' . $e->getMessage());
        }
    }

    private function syncLeaveBalance(string $collection, ?string $email): void
    {
        if (!in_array($collection, ['leaves', 'employeeMeta'], true)) {
            return;
        }
        try {
            \App\Support\LeaveBalance::syncByEmail($email);
        } catch (\Throwable $e) {
            \Log::warning('Sinkron sisa cuti gagal: ' . $e->getMessage()); // jangan menggagalkan penyimpanan
        }
    }

    // HR/Admin mengubah departemen di Edit Data: posisi dan divisi (penentu peran login) ikut berubah
    private function syncAssignmentFromMeta(Request $request, array $data): void
    {
        try {
            $actorRole = $request->user()->role();
            $dept = (string) ($data['department'] ?? '');
            $email = strtolower((string) ($data['email'] ?? ''));
            $divisionOf = ['Ops' => 'Operational', 'Product' => 'Product', 'Project' => 'Project', 'Sales' => 'Sales', 'HR' => 'HR', 'Finance' => 'Finance', 'Admin' => 'Administration'];
            if (!in_array($actorRole, ['hr', 'admin'], true) || !isset($divisionOf[$dept]) || $email === '') {
                return;
            }

            $emp = DB::table('employees')->join('users', 'users.id', '=', 'employees.user_id')
                ->whereRaw('lower(users.email) = ?', [$email])->first(['employees.id', 'employees.user_id', 'employees.position_id', 'employees.division_id']);
            if (!$emp) {
                return;
            }
            $curPos = strtolower((string) DB::table('positions')->where('id', $emp->position_id)->value('name'));
            $targetPos = $curPos;
            if (in_array($dept, ['HR', 'Finance', 'Admin'], true)) {
                $targetPos = $dept === 'Admin' ? 'admin' : strtolower($dept);
            } elseif (in_array($curPos, ['hr', 'finance', 'admin', 'it administrator'], true)) {
                $targetPos = 'staff';
            }
            if ($targetPos === 'admin' && $curPos !== 'admin' && $actorRole !== 'admin') {
                return; // hanya Admin yang boleh menjadikan Admin
            }
            if (in_array($curPos, ['admin', 'it administrator'], true) && $targetPos !== $curPos && $actorRole !== 'admin') {
                return; // hanya Admin yang boleh mencabut peran Admin
            }
            if ($emp->user_id === $request->user()->id && $actorRole === 'admin' && $targetPos !== 'admin') {
                return; // Admin tidak mencabut perannya sendiri
            }

            $posId = DB::table('positions')->whereRaw('lower(name) = ?', [$targetPos])->value('id');
            $divId = DB::table('divisions')->whereRaw('lower(name) = ?', [strtolower($divisionOf[$dept])])->value('id');
            $upd = array_filter(['position_id' => $posId, 'division_id' => $divId], fn ($v) => $v !== null);
            $changed = ($upd['position_id'] ?? $emp->position_id) != $emp->position_id || ($upd['division_id'] ?? $emp->division_id) != $emp->division_id;
            if ($upd && $changed) {
                DB::table('employees')->where('id', $emp->id)->update($upd + ['updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Sinkron peran dari data karyawan gagal: ' . $e->getMessage());
        }
    }

    private function mirrorLeave(string $collection, array $data, bool $remove = false): void
    {
        if ($collection !== 'leaves') {
            return;
        }
        try {
            $remove ? \App\Support\CutiMirror::remove($data) : \App\Support\CutiMirror::sync($data);
        } catch (\Throwable $e) {
            \Log::warning('Salin cuti ke tabel cuti gagal: ' . $e->getMessage());
        }
    }

    private function mirrorLoan(string $collection, array $data, bool $remove = false): void
    {
        if ($collection !== 'loans') {
            return;
        }
        try {
            $remove ? \App\Support\LoanMirror::remove($data) : \App\Support\LoanMirror::sync($data);
        } catch (\Throwable $e) {
            \Log::warning('Salin pinjaman ke tabel loans gagal: ' . $e->getMessage());
        }
    }

    private function mirrorAttendance(string $collection, array $data, bool $remove = false): void
    {
        if ($collection !== 'attendance') {
            return;
        }
        try {
            $remove ? \App\Support\AttendanceMirror::remove($data) : \App\Support\AttendanceMirror::sync($data);
        } catch (\Throwable $e) {
            \Log::warning('Salin absensi ke tabel attendances gagal: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, string $collection, string $id): JsonResponse
    {
        $this->guard($collection);
        abort_unless(in_array($request->user()->role(), ['hr', 'admin'], true), 403, 'Tidak diizinkan.');
        $row = DB::table('records')->where(['collection' => $collection, 'id' => $id])->first();
        DB::table('records')->where(['collection' => $collection, 'id' => $id])->delete();
        if ($row && $collection === 'attendance') {
            $this->logAttendance($request, $id, 'deleted', \App\Support\PhotoCrypt::decrypt(json_decode($row->data, true) ?: []), null);
        }
        if ($row) {
            $this->mirrorAttendance($collection, json_decode($row->data, true) ?: [], true);
            $this->mirrorLoan($collection, json_decode($row->data, true) ?: [], true);
            $this->mirrorLeave($collection, json_decode($row->data, true) ?: [], true);
        }
        $this->syncLeaveBalance($collection, $row->owner_email ?? null);
        if ($row && $collection === 'leaves' && $row->owner_email) {
            \App\Support\AbsentMarker::safeReconcile($row->owner_email);
        }

        return response()->json(['status' => 'success']);
    }
}
