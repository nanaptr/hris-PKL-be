<?php

namespace Tests\Feature\Hris;

use App\Models\Position;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Tanggal gajian diubah Admin -> jadwal potong cicilan pinjaman aktif langsung ikut
class PayrollDayChangeTest extends HrisTestCase
{
    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00', config('hris.timezone')));
        $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $this->admin = $this->makeUser('admin@example.test', 'Admin', 'Admin', 'Admin');
        $this->makeUser('staff@example.test', 'Staff', 'Product', 'Staf Satu');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function activeLoan(string $id, string $disbursedAt, string $next, int $amount = 3000000, int $tenor = 3): void
    {
        DB::table('records')->insert(['collection' => 'loans', 'id' => $id, 'owner_email' => 'staff@example.test', 'created_at' => now(), 'updated_at' => now(),
            'data' => json_encode(['id' => $id, 'email' => 'staff@example.test', 'name' => 'Staf Satu', 'status' => 'ACTIVE', 'stageStep' => 3,
                'amount' => $amount, 'tenor' => $tenor, 'monthly' => (int) round($amount / $tenor), 'paid' => 0, 'remaining' => $amount,
                'nextInstallment' => (int) round($amount / $tenor), 'disbursedAt' => $disbursedAt, 'nextPayrollDate' => $next])]);
    }

    private function loan(string $id): array
    {
        return json_decode(DB::table('records')->where(['collection' => 'loans', 'id' => $id])->value('data'), true);
    }

    public function test_changing_payroll_day_reschedules_active_loans_immediately(): void
    {
        $this->activeLoan('LN-NOV', '18 Nov 2026', '2026-12-25');

        $this->actingAsUser($this->admin)->putJson('/api/settings', ['payrollDay' => 26])->assertOk();

        $ln = $this->loan('LN-NOV');
        $this->assertSame('2026-12-26', $ln['nextPayrollDate']); // cicilan pertama tetap bulan sesudah pencairan
        $this->assertEmpty($ln['paymentHistory'] ?? []);
        $this->assertSame(3000000, (int) $ln['remaining']);
    }

    public function test_installment_already_due_under_the_new_day_is_deducted_right_away_and_only_once(): void
    {
        $this->activeLoan('LN-OCT', '10 Oct 2026', '2026-11-28');

        // Dimajukan ke tanggal 20: cicilan November sudah jatuh tempo -> langsung terpotong
        $this->actingAsUser($this->admin)->putJson('/api/settings', ['payrollDay' => 20])->assertOk();
        $ln = $this->loan('LN-OCT');
        $this->assertCount(1, $ln['paymentHistory']);
        $this->assertSame('2026-11-20', $ln['paymentHistory'][0]['date']);
        $this->assertSame(2000000, (int) $ln['remaining']);
        $this->assertSame('2026-12-20', $ln['nextPayrollDate']);

        // Diubah lagi ke tanggal 26 (hari ini): November sudah terpotong, tidak dipotong dua kali
        $this->putJson('/api/settings', ['payrollDay' => 26])->assertOk();
        $ln = $this->loan('LN-OCT');
        $this->assertCount(1, $ln['paymentHistory']);
        $this->assertSame('2026-12-26', $ln['nextPayrollDate']);
    }

    public function test_with_auto_deduction_off_the_schedule_follows_but_nothing_is_deducted(): void
    {
        $this->activeLoan('LN-OCT', '10 Oct 2026', '2026-11-28');

        $this->actingAsUser($this->admin)->putJson('/api/settings', ['autoPayrollDeduction' => false, 'payrollDay' => 20])->assertOk();
        $ln = $this->loan('LN-OCT');
        $this->assertEmpty($ln['paymentHistory'] ?? []);
        $this->assertSame('2026-11-20', $ln['nextPayrollDate']);
    }

    public function test_minimum_loan_amount_is_no_longer_a_setting(): void
    {
        $this->actingAsUser($this->admin)->putJson('/api/settings', ['minLoanAmount' => 5000000])->assertOk();
        $this->assertArrayNotHasKey('minLoanAmount', $this->getJson('/api/settings')->assertOk()->json('data'));
    }
}
