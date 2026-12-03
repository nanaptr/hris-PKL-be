<?php

namespace Tests\Feature\Hris;

use App\Models\Position;
use Illuminate\Support\Facades\DB;

// Alur persetujuan cuti & pinjaman ditegakkan server, plus hak akses data induk, validasi nama
class ApprovalFlowGuardTest extends HrisTestCase
{
    private $staff, $staff2, $pm, $pmSales, $hr, $hr2, $finance, $finance2, $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $this->staff = $this->makeUser('staff@example.test', 'Staff', 'Product', 'Staf Satu');
        $this->staff2 = $this->makeUser('staff2@example.test', 'Staff', 'Sales', 'Staf Dua');
        $this->pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product', 'PM Product');
        $this->pmSales = $this->makeUser('pms@example.test', 'Product Manager', 'Sales', 'PM Sales');
        $this->hr = $this->makeUser('hr@example.test', 'HR', 'HR', 'HR Satu');
        $this->hr2 = $this->makeUser('hr2@example.test', 'HR', 'HR', 'HR Dua');
        $this->finance = $this->makeUser('fin@example.test', 'Finance', 'Finance', 'Fin Satu');
        $this->finance2 = $this->makeUser('fin2@example.test', 'Finance', 'Finance', 'Fin Dua');
        $this->admin = $this->makeUser('admin@example.test', 'Admin', 'Admin', 'Admin');
        foreach (['staff@example.test', 'staff2@example.test', 'pm@example.test', 'hr@example.test', 'fin@example.test'] as $e) {
            DB::table('records')->insert(['collection' => 'salaries', 'id' => $e, 'owner_email' => $e,
                'data' => json_encode(['id' => $e, 'email' => $e, 'salary' => 7000000]), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function sick(string $email, string $start = '2026-11-03', string $end = '2026-11-03', array $extra = []): array
    {
        return array_merge(['email' => $email, 'leaveType' => 'Cuti Sakit', 'startDate' => $start, 'endDate' => $end, 'days' => 1, 'status' => 'Pending'], $extra);
    }

    private function rec(string $col, string $id, array $data)
    {
        return $this->putJson("/api/records/{$col}/{$id}", ['data' => $data]);
    }

    private function stored(string $col, string $id): array
    {
        return json_decode(DB::table('records')->where(['collection' => $col, 'id' => $id])->value('data'), true);
    }

    // cuti

    public function test_employee_cannot_create_an_already_approved_leave_or_one_for_someone_else(): void
    {
        $this->actingAsUser($this->staff);
        $this->rec('leaves', 'LV-1', $this->sick('staff@example.test', extra: ['status' => 'ACC HR Final']))->assertStatus(422);
        $this->rec('leaves', 'LV-2', $this->sick('staff2@example.test'))->assertForbidden();
        $this->rec('leaves', 'LV-3', $this->sick('staff@example.test', extra: ['hrApprovedByEmail' => 'x@y.z']))->assertOk();
        $this->assertArrayNotHasKey('hrApprovedByEmail', $this->stored('leaves', 'LV-3'));
    }

    public function test_leave_must_go_through_the_addressed_approver_then_hr(): void
    {
        $this->actingAsUser($this->staff)->rec('leaves', 'LV-1', $this->sick('staff@example.test', extra: ['approverEmails' => ['pm@example.test']]))->assertOk();
        $lv = $this->stored('leaves', 'LV-1');

        // PM divisi lain, Finance, Admin tidak boleh; HR tidak boleh langsung final dari Pending
        $this->actingAsUser($this->pmSales)->rec('leaves', 'LV-1', ['status' => 'Approved (Pending HR Final)'] + $lv)->assertForbidden();
        $this->actingAsUser($this->finance)->rec('leaves', 'LV-1', ['status' => 'ACC HR Final'] + $lv)->assertForbidden();
        $this->actingAsUser($this->admin)->rec('leaves', 'LV-1', ['status' => 'ACC HR Final'] + $lv)->assertForbidden();
        $this->actingAsUser($this->hr)->rec('leaves', 'LV-1', ['status' => 'ACC HR Final'] + $lv)->assertForbidden();
        $this->actingAsUser($this->pm)->rec('leaves', 'LV-1', ['status' => 'ACC HR Final'] + $lv)->assertForbidden();

        // PM yang dituju menyetujui; isi pengajuan tidak bisa diubah penyetuju
        $this->actingAsUser($this->pm)->rec('leaves', 'LV-1', array_merge($lv, ['status' => 'Approved (Pending HR Final)', 'days' => 9, 'approvedByEmail' => 'palsu@x.y']))->assertOk();
        $lv = $this->stored('leaves', 'LV-1');
        $this->assertSame('Approved (Pending HR Final)', $lv['status']);
        $this->assertSame(1, $lv['days']);
        $this->assertSame('pm@example.test', $lv['approvedByEmail']);

        $this->actingAsUser($this->pm)->rec('leaves', 'LV-1', ['status' => 'ACC HR Final'] + $lv)->assertForbidden();
        $this->actingAsUser($this->hr)->rec('leaves', 'LV-1', array_merge($lv, ['status' => 'ACC HR Final']))->assertOk();
        $this->assertSame('ACC HR Final', $this->stored('leaves', 'LV-1')['status']);
    }

    public function test_unaddressed_leave_can_be_approved_by_a_team_approver_only(): void
    {
        $this->actingAsUser($this->staff)->rec('leaves', 'LV-1', $this->sick('staff@example.test'))->assertOk();
        $lv = $this->stored('leaves', 'LV-1');
        $this->actingAsUser($this->pmSales)->rec('leaves', 'LV-1', ['status' => 'Rejected'] + $lv)->assertForbidden();
        $this->actingAsUser($this->pm)->rec('leaves', 'LV-1', ['status' => 'Rejected', 'rejectionReason' => 'Bentrok jadwal'] + $lv)->assertOk();
    }

    public function test_leave_goes_straight_to_hr_only_for_requesters_without_an_approver(): void
    {
        // Staf Product punya PM di timnya: tetap menunggu PM walau klien mengirim status tahap HR
        $this->actingAsUser($this->staff)->rec('leaves', 'LV-1', $this->sick('staff@example.test', extra: ['status' => 'Approved (Pending HR Final)']))->assertOk();
        $this->assertSame('Pending', $this->stored('leaves', 'LV-1')['status']);
        // HR (tanpa atasan) dan Finance langsung ke tahap HR
        $this->actingAsUser($this->hr)->rec('leaves', 'LV-2', $this->sick('hr@example.test', extra: ['status' => 'Approved (Pending HR Final)']))->assertOk();
        $this->assertSame('Approved (Pending HR Final)', $this->stored('leaves', 'LV-2')['status']);
        $this->actingAsUser($this->finance)->rec('leaves', 'LV-3', $this->sick('fin@example.test', extra: ['status' => 'Approved (Pending HR Final)']))->assertOk();
        $this->assertSame('Approved (Pending HR Final)', $this->stored('leaves', 'LV-3')['status']);
    }

    public function test_approver_reads_only_team_leaves(): void
    {
        $this->actingAsUser($this->staff)->rec('leaves', 'LV-P', $this->sick('staff@example.test'))->assertOk();
        $this->actingAsUser($this->staff2)->rec('leaves', 'LV-S', $this->sick('staff2@example.test'))->assertOk();
        $ids = collect($this->actingAsUser($this->pm)->getJson('/api/records/leaves')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame(['LV-P'], $ids);
        $this->assertCount(2, $this->actingAsUser($this->hr)->getJson('/api/records/leaves')->json('data'));
        $this->assertCount(0, $this->actingAsUser($this->pm)->getJson('/api/records/loans')->json('data'));
    }

    public function test_overlapping_leave_is_rejected_until_the_first_is_cancelled(): void
    {
        $this->actingAsUser($this->staff);
        $this->rec('leaves', 'LV-1', $this->sick('staff@example.test', '2026-11-03', '2026-11-04'))->assertOk();
        $this->rec('leaves', 'LV-2', $this->sick('staff@example.test', '2026-11-04', '2026-11-04'))->assertStatus(422);
        $this->rec('leaves', 'LV-1', array_merge($this->stored('leaves', 'LV-1'), ['status' => 'Cancelled']))->assertOk();
        $this->rec('leaves', 'LV-2', $this->sick('staff@example.test', '2026-11-04', '2026-11-04'))->assertOk();
    }

    // pinjaman

    private function loan(string $email, array $extra = []): array
    {
        return array_merge(['email' => $email, 'status' => 'Pending', 'amount' => 3000000, 'tenor' => 3, 'paid' => 0, 'stageStep' => 1], $extra);
    }

    public function test_new_loan_amount_salary_cap_and_single_open_loan(): void
    {
        $this->actingAsUser($this->staff);
        foreach ([-5000000, 0, 1500.5, 7000001, 'abc'] as $bad) {
            $this->rec('loans', 'LN-X', $this->loan('staff@example.test', ['amount' => $bad]))->assertStatus(422);
        }
        $this->rec('loans', 'LN-0', $this->loan('staff@example.test', ['status' => 'ACTIVE', 'stageStep' => 3]))->assertForbidden();
        $this->rec('loans', 'LN-1', $this->loan('staff@example.test', ['stageStep' => 2, 'hrReview' => 'Skipped']))->assertOk();
        $ln = $this->stored('loans', 'LN-1');
        $this->assertSame('Pending', $ln['status']);
        $this->assertSame('Pending', $ln['hrReview']); // karyawan biasa tetap lewat verifikasi HR
        $this->assertSame(1, $ln['stageStep']);
        $this->assertSame(3000000, $ln['remaining']);
        $this->rec('loans', 'LN-2', $this->loan('staff@example.test'))->assertStatus(422); // masih ada pinjaman menunggu

        // Tanpa data gaji tidak bisa mengajukan; Finance tidak bisa membuat pinjaman atas nama orang lain
        $this->actingAsUser($this->pmSales)->rec('loans', 'LN-3', $this->loan('pms@example.test'))->assertStatus(422);
        $this->actingAsUser($this->finance)->rec('loans', 'LN-4', $this->loan('staff2@example.test', ['status' => 'ACTIVE', 'stageStep' => 3]))->assertForbidden();

        // Tidak ada nominal minimum: batasnya hanya 1x gaji
        $this->actingAsUser($this->hr)->rec('loans', 'LN-5', $this->loan('hr@example.test', ['amount' => 100000, 'tenor' => 1]))->assertOk();
        $this->assertSame(100000, $this->stored('loans', 'LN-5')['remaining']);
    }

    public function test_loan_stages_are_bound_to_hr_then_finance(): void
    {
        $this->actingAsUser($this->staff)->rec('loans', 'LN-1', $this->loan('staff@example.test'))->assertOk();
        $ln = $this->stored('loans', 'LN-1');

        $this->actingAsUser($this->pm)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 2]))->assertForbidden();
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE']))->assertForbidden();
        $this->actingAsUser($this->hr)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 2, 'hrReview' => 'Approved', 'amount' => 1]))->assertOk();
        $ln = $this->stored('loans', 'LN-1');
        $this->assertSame(2, $ln['stageStep']);
        $this->assertSame(3000000, $ln['amount']);

        $this->actingAsUser($this->hr)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE']))->assertForbidden();
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE', 'remaining' => 0]))->assertStatus(422);
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE', 'financeReview' => 'Approved', 'nextPayrollDate' => '2026-12-25']))->assertOk();
        $this->assertSame('ACTIVE', $this->stored('loans', 'LN-1')['status']);
    }

    public function test_owner_cannot_cancel_or_zero_an_active_loan_but_can_request_payoff_confirmed_by_finance(): void
    {
        $this->actingAsUser($this->pm)->rec('loans', 'LN-1', $this->loan('pm@example.test'))->assertOk();
        $ln = $this->stored('loans', 'LN-1');
        $this->actingAsUser($this->hr)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 2]))->assertOk();
        $ln = $this->stored('loans', 'LN-1');
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE']))->assertOk();
        $ln = $this->stored('loans', 'LN-1');

        $this->actingAsUser($this->pm);
        $this->rec('loans', 'LN-1', array_merge($ln, ['status' => 'Cancelled']))->assertForbidden();
        $this->rec('loans', 'LN-1', array_merge($ln, ['remaining' => 0]))->assertForbidden();
        $this->rec('loans', 'LN-1', array_merge($ln, ['payoffRequest' => ['status' => 'Pending', 'amount' => 1]]))->assertOk();
        $ln = $this->stored('loans', 'LN-1');
        $this->assertSame(3000000.0, (float) $ln['payoffRequest']['amount']);

        // Finance: pelunasan harus konsisten dengan riwayat pembayaran
        $pay = ['date' => '2026-11-26', 'amount' => 3000000, 'source' => 'payoff'];
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['status' => 'COMPLETED', 'remaining' => 0, 'paid' => 3000000,
            'payoffRequest' => ['status' => 'Confirmed'] + $ln['payoffRequest']]))->assertStatus(422); // tanpa riwayat
        $this->actingAsUser($this->finance)->rec('loans', 'LN-1', array_merge($ln, ['status' => 'COMPLETED', 'remaining' => 0, 'paid' => 3000000,
            'paymentHistory' => [$pay], 'payoffRequest' => ['status' => 'Confirmed'] + $ln['payoffRequest']]))->assertOk();
        $this->assertSame('COMPLETED', $this->stored('loans', 'LN-1')['status']);
    }

    public function test_hr_loan_skips_hr_stage_and_finance_cannot_approve_own_loan(): void
    {
        $this->actingAsUser($this->hr)->rec('loans', 'LN-H', $this->loan('hr@example.test'))->assertOk();
        $this->assertSame(2, $this->stored('loans', 'LN-H')['stageStep']);
        $this->actingAsUser($this->finance)->rec('loans', 'LN-F', $this->loan('fin@example.test'))->assertOk();
        $ln = $this->stored('loans', 'LN-F');
        $this->actingAsUser($this->hr2)->rec('loans', 'LN-F', array_merge($ln, ['stageStep' => 2]))->assertOk();
        $ln = $this->stored('loans', 'LN-F');
        $this->actingAsUser($this->finance)->rec('loans', 'LN-F', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE']))->assertForbidden();
        $this->actingAsUser($this->finance2)->rec('loans', 'LN-F', array_merge($ln, ['stageStep' => 3, 'status' => 'ACTIVE']))->assertOk();
    }

    // data induk, nama, login

    public function test_master_data_writes_are_admin_only_and_contracts_hr_admin_only(): void
    {
        $this->actingAsUser($this->staff);
        $this->getJson('/api/positions')->assertOk();
        $this->getJson('/api/divisions')->assertOk();
        $this->postJson('/api/positions', ['name' => 'Hacker'])->assertForbidden();
        $this->putJson('/api/positions/' . $this->positions['Staff'], ['name' => 'hr'])->assertForbidden();
        $this->postJson('/api/divisions', ['name' => 'X'])->assertForbidden();
        $this->getJson('/api/contracts')->assertForbidden();
        $this->deleteJson('/api/contracts/1')->assertForbidden();
        $this->assertSame('Staff', DB::table('positions')->where('id', $this->positions['Staff'])->value('name'));
        $this->actingAsUser($this->hr)->getJson('/api/contracts')->assertOk();
    }

    public function test_name_with_html_is_rejected(): void
    {
        $this->actingAsUser($this->staff)->putJson('/api/profile', ['name' => 'Kekey<img src=x onerror=alert(1)>'])->assertStatus(422);
        $this->actingAsUser($this->staff)->putJson('/api/profile', ['name' => "Siti Nur'aini, S.Kom."])->assertOk();
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['email' => 'staff@example.test', 'password' => 'salah-terus'])->assertStatus(401);
        }
        $this->postJson('/login', ['email' => 'staff@example.test', 'password' => 'secret-pass'])->assertStatus(429);
    }
}
