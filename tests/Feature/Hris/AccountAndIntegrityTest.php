<?php

namespace Tests\Feature\Hris;

use App\Models\Position;
use App\Support\AppSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountAndIntegrityTest extends HrisTestCase
{
    private function login($user, string $password): ?string
    {
        $res = $this->postJson('/login', ['email' => $user->email, 'password' => $password]);
        $this->app['auth']->forgetGuards();

        return $res->status() === 200 ? $res->json('data.token') : null;
    }

    public function test_password_change_and_admin_reset_are_stored_on_the_server(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $this->actingAsUser($staff)->putJson('/api/profile/password', ['current_password' => 'salah-sekali', 'password' => 'BaruSekali1'])
            ->assertStatus(422)->assertSee('tidak sesuai', false);
        $this->actingAsUser($staff)->putJson('/api/profile/password', ['current_password' => 'secret-pass', 'password' => 'pendek'])->assertStatus(422);
        $this->actingAsUser($staff)->putJson('/api/profile/password', ['current_password' => 'secret-pass', 'password' => 'BaruSekali1'])->assertOk();
        $this->assertTrue(Hash::check('BaruSekali1', $staff->fresh()->password));

        $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $admin = $this->makeUser('a@example.test', 'Admin', 'Admin');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $this->actingAsUser($hr)->putJson('/api/users/s@example.test/password', ['password' => 'Lenna12345'])->assertStatus(403);
        $staff->createToken('t');
        $this->actingAsUser($admin)->putJson('/api/users/s@example.test/password', ['password' => 'Lenna12345'])->assertOk();
        $this->assertTrue(Hash::check('Lenna12345', $staff->fresh()->password));
        $this->assertSame(0, $staff->tokens()->count()); // sesi lama diakhiri
    }

    public function test_only_admin_can_create_or_demote_an_admin(): void
    {
        $adminPos = $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $admin = $this->makeUser('a@example.test', 'Admin', 'Admin');

        $this->actingAsUser($hr)->postJson('/api/employees', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'Lenna123',
            'position_id' => $adminPos, 'division_id' => $this->divisions['Admin'], 'join_date' => '2026-01-01'])->assertStatus(403);

        // HR memindahkan Admin ke divisi Product lewat data karyawan: peran Admin tidak dicabut
        $this->actingAsUser($hr)->putJson('/api/records/employeeMeta/a@example.test', ['data' => ['id' => 'a@example.test', 'email' => 'a@example.test', 'department' => 'Product']])->assertOk();
        $this->assertSame($adminPos, (int) DB::table('employees')->where('user_id', $admin->id)->value('position_id'));
    }

    public function test_deactivating_an_account_ends_its_sessions(): void
    {
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $staff->createToken('aktif');
        $this->actingAsUser($hr)->putJson('/api/records/employeeMeta/s@example.test', ['data' => ['id' => 's@example.test', 'email' => 's@example.test', 'status' => 'Inactive']])->assertOk();
        $this->assertSame(0, $staff->tokens()->count());
    }

    public function test_payroll_does_not_deduct_a_payoff_or_manual_transfer_again(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $loan = ['id' => 'LN-1', 'email' => 's@example.test', 'status' => 'COMPLETED', 'paymentHistory' => [
            ['date' => '2026-11-25', 'amount' => 500000, 'source' => 'auto-payroll'],
            ['date' => '2026-11-27', 'amount' => 1500000, 'source' => 'payoff'],
            ['date' => '2026-11-10', 'amount' => 200000, 'source' => 'manual'],
        ]];
        DB::table('records')->insert(['collection' => 'loans', 'id' => 'LN-1', 'owner_email' => 's@example.test', 'data' => json_encode($loan), 'created_at' => now(), 'updated_at' => now()]);
        $m = new \ReflectionMethod(\App\Support\PayrollService::class, 'loanDeduction');
        $m->setAccessible(true);
        $this->assertSame(500000, $m->invoke(null, 's@example.test', Carbon::parse('2026-11-01')));
    }

    public function test_an_existing_leave_or_loan_cannot_be_taken_over_by_another_owner(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        DB::table('records')->insert(['collection' => 'loans', 'id' => 'LN-9', 'owner_email' => 's@example.test',
            'data' => json_encode(['id' => 'LN-9', 'email' => 's@example.test', 'status' => 'Pending', 'amount' => 1000000, 'tenor' => 2]), 'created_at' => now(), 'updated_at' => now()]);
        // ID sama dari pengajuan HR sendiri: ditolak, data karyawan lain tidak tertimpa
        $this->actingAsUser($hr)->putJson('/api/records/loans/LN-9', ['data' => ['email' => 'hr@example.test', 'status' => 'Pending', 'amount' => 5000000, 'tenor' => 2]])->assertStatus(409);
        $this->assertSame('s@example.test', DB::table('records')->where('id', 'LN-9')->value('owner_email'));
    }

    public function test_leave_for_next_year_uses_next_years_quota(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta'));
        AppSettings::update(['leaveNoticeDays' => 5, 'maxLeavePerRequest' => 3, 'defaultLeaveQuota' => 2]);
        // Kuota 2026 habis (2 hari ACC final)
        DB::table('records')->insert(['collection' => 'leaves', 'id' => 'old', 'owner_email' => 's@example.test',
            'data' => json_encode(['id' => 'old', 'email' => 's@example.test', 'leaveType' => 'Cuti Tahunan', 'status' => 'ACC HR Final', 'period' => '02 Nov 2026 — 03 Nov 2026', 'days' => 2]), 'created_at' => now(), 'updated_at' => now()]);
        $send = fn ($id, $a, $b) => $this->actingAsUser($staff)->putJson("/api/records/leaves/{$id}", ['data' => [
            'email' => 's@example.test', 'leaveType' => 'Cuti Tahunan', 'period' => "{$a} — {$b}", 'startDate' => $a, 'endDate' => $b, 'status' => 'Pending', 'days' => 1]]);
        $send('dec', '2026-12-28', '2026-12-28')->assertStatus(422)->assertSee('tidak cukup', false);
        $send('jan', '2027-01-11', '2027-01-12')->assertOk();
    }

    public function test_hr_sets_the_contract_and_the_loan_tenor_follows_it(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00', 'Asia/Jakarta'));
        AppSettings::update(['maxLoanTenor' => 12, 'payrollDay' => 25]);
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $id = $staff->employee_id;

        // Belum ada kontrak: ubah tanggal masuk tidak error, tenor mengikuti maksimal Pengaturan
        $this->actingAsUser($hr)->putJson("/api/employees/{$id}", ['join_date' => '2024-02-01'])->assertOk();
        $this->actingAsUser($staff)->getJson('/api/loans/tenor-limit')->assertOk()->assertJsonPath('data.max', 12);

        // HR mengatur kontrak PKWT sampai 28 Feb 2027: gajian 25 Des, 25 Jan, 25 Feb -> maks 3 bulan
        $this->actingAsUser($hr)->putJson("/api/employees/{$id}", ['contract' => ['contract_type' => 'PKWT']])->assertStatus(422);
        $this->actingAsUser($hr)->putJson("/api/employees/{$id}", ['contract' => ['contract_type' => 'PKWT', 'end_date' => '2027-02-28']])->assertOk();
        $this->actingAsUser($staff)->getJson('/api/loans/tenor-limit')->assertOk()->assertJsonPath('data.max', 3)->assertJsonPath('data.limitedByContract', true);
        $this->actingAsUser($hr)->getJson('/api/employees?perPage=50')->assertOk()->assertJsonFragment(['contract_type' => 'PKWT']);

        // Diangkat menjadi karyawan tetap: kembali ke maksimal Pengaturan
        $this->actingAsUser($hr)->putJson("/api/employees/{$id}", ['contract' => ['contract_type' => 'PKWTT']])->assertOk();
        $this->actingAsUser($staff)->getJson('/api/loans/tenor-limit')->assertOk()->assertJsonPath('data.max', 12);
    }

    public function test_employee_cannot_change_own_position_or_balance_through_the_employee_endpoint(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $hrPos = $this->positions['HR'];
        $this->actingAsUser($staff)->putJson("/api/employees/{$staff->employee_id}", ['position_id' => $hrPos, 'sisa_cuti' => 99, 'join_date' => '2020-01-01', 'password' => 'diganti123'])->assertOk();
        $e = DB::table('employees')->where('id', $staff->employee_id)->first();
        $this->assertSame($this->positions['Staff'], (int) $e->position_id);
        $this->assertSame(12, (int) $e->sisa_cuti);
        $this->assertSame('2024-01-01', substr((string) $e->join_date, 0, 10));
        $this->assertTrue(Hash::check('secret-pass', $staff->fresh()->password));
    }

    public function test_payroll_absent_days_follow_attendance_leave_join_date_and_role(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta')); // dihitung s/d kemarin (Kamis 19 Nov)
        $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $admin = $this->makeUser('a@example.test', 'Admin', 'Admin');
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $new = $this->makeUser('n@example.test', 'Staff', 'Product');
        DB::table('employees')->where('id', $new->employee_id)->update(['join_date' => '2026-11-17']);
        // Staff: hadir 2 Nov, sakit disetujui 3-4 Nov
        DB::table('records')->insert(['collection' => 'attendance', 'id' => 'A1', 'owner_email' => 's@example.test',
            'data' => json_encode(['email' => 's@example.test', 'rawDate' => '02 Nov 2026', 'clockIn' => '08:00']), 'created_at' => now(), 'updated_at' => now()]);
        // Sakit 3-4 Nov lewat alur sungguhan: diajukan karyawan, disetujui HR final -> tersalin ke tabel cuti (CutiMirror)
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $leave = ['email' => 's@example.test', 'leaveType' => 'Cuti Sakit', 'period' => '2026-11-03 — 2026-11-04', 'startDate' => '2026-11-03', 'endDate' => '2026-11-04', 'status' => 'Approved (Pending HR Final)', 'days' => 2]; // divisi tanpa atasan: langsung ke HR
        $this->actingAsUser($staff)->putJson('/api/records/leaves/LV-S', ['data' => $leave])->assertOk();
        $stored = json_decode(DB::table('records')->where('id', 'LV-S')->value('data'), true);
        $this->actingAsUser($hr)->putJson('/api/records/leaves/LV-S', ['data' => array_merge($stored, ['status' => 'ACC HR Final'])])->assertOk();
        $this->assertSame('approved', DB::table('cuti')->where('record_id', 'LV-S')->value('status'));
        $start = Carbon::createFromFormat('Y-m-d', '2026-11-01', 'Asia/Jakarta')->startOfDay();
        $emp = fn ($u) => (object) ['id' => $u->employee_id, 'email' => $u->email, 'join_date' => DB::table('employees')->where('id', $u->employee_id)->value('join_date')];

        $this->assertSame(0.0, \App\Support\PayrollService::absentDaysAuto($emp($admin), $start));   // Admin tidak memakai absensi
        $this->assertSame(11.0, \App\Support\PayrollService::absentDaysAuto($emp($staff), $start));  // 14 hari kerja - hadir 1 - sakit 2
        $this->assertSame(3.0, \App\Support\PayrollService::absentDaysAuto($emp($new), $start));     // masuk 17 Nov: 17, 18, 19
    }


    public function test_renaming_an_employee_updates_names_stored_in_records(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product', 'Saher');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR', 'Keonho');
        $leave = ['id' => 'LV-1', 'email' => 's@example.test', 'name' => 'Saher', 'status' => 'Approved',
            'approvedBy' => 'ilham (Head Div / PM)', 'hrApprovedBy' => 'Keonho (HR Admin)', 'hrApprovedByEmail' => 'hr@example.test'];
        DB::table('records')->insert(['collection' => 'leaves', 'id' => 'LV-1', 'owner_email' => 's@example.test', 'data' => json_encode($leave), 'created_at' => now(), 'updated_at' => now()]);
        $loan = ['id' => 'LN-9', 'email' => 'hr@example.test', 'name' => 'Keonho', 'status' => 'ACTIVE', 'hrApprovedBy' => 'Keonho'];
        DB::table('records')->insert(['collection' => 'loans', 'id' => 'LN-9', 'owner_email' => 'hr@example.test', 'data' => json_encode($loan), 'created_at' => now(), 'updated_at' => now()]);

        // Karyawan mengganti namanya sendiri lewat profil
        $this->actingAsUser($staff)->putJson('/api/profile', ['name' => 'Saher Putra'])->assertOk()->assertJsonPath('data.name', 'Saher Putra');
        // HR mengganti namanya sendiri: nama penyetuju di catatan orang lain ikut berubah
        $this->actingAsUser($hr)->putJson('/api/profile', ['name' => 'Keonho Kim'])->assertOk();

        $l = json_decode(DB::table('records')->where('id', 'LV-1')->value('data'), true);
        $this->assertSame('Saher Putra', $l['name']);
        $this->assertSame('Keonho Kim (HR Admin)', $l['hrApprovedBy']);
        $this->assertSame('ilham (Head Div / PM)', $l['approvedBy']);
        $n = json_decode(DB::table('records')->where('id', 'LN-9')->value('data'), true);
        $this->assertSame('Keonho Kim', $n['name']);
        $this->assertSame('Keonho Kim', $n['hrApprovedBy']);
    }
}
