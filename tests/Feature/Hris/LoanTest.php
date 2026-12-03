<?php

namespace Tests\Feature\Hris;

use App\Mail\LoanDecisionMail;
use App\Models\Loan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class LoanTest extends HrisTestCase
{
    private $staff;
    private $hr;
    private $fin;
    private $ceo;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00', 'Asia/Jakarta'));

        $this->staff = $this->makeUser('staff@example.test', 'Staff', 'Product', 'Staff Satu');
        $this->hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $this->fin = $this->makeUser('fin@example.test', 'Finance', 'Finance');
        $this->ceo = $this->makeUser('ceo@example.test', 'CEO', 'Admin');
    }

    private function apply(array $o = [])
    {
        return $this->actingAsUser($this->staff)->postJson('/api/loans', $o + [
            'title' => 'Biaya sekolah', 'reason' => 'Uang pangkal', 'amount' => 6000000, 'tenor' => 6,
        ]);
    }

    private function contract(string $type, string $end): void
    {
        \App\Models\Contract::create(['employee_id' => $this->staff->employee->id, 'contract_type' => $type,
            'start_date' => '2026-01-01', 'end_date' => $end, 'description' => 'tes']);
    }

    public function test_tenor_is_free_from_1_up_to_the_setting_maximum(): void
    {
        foreach ([1, 2, 5, 12] as $t) {
            $this->apply(['tenor' => $t])->assertCreated();
        }
        $this->apply(['tenor' => 13])->assertStatus(422)->assertJsonValidationErrors('tenor');
        $this->apply(['tenor' => 0])->assertStatus(422)->assertJsonValidationErrors('tenor');
    }

    public function test_tenor_is_capped_by_remaining_pkwt_contract(): void
    {
        // Sekarang 9 Nov 2026, gajian tgl 25: cicilan 25 Des, 25 Jan, 25 Feb masih sebelum kontrak berakhir 28 Feb 2027
        $this->contract('PKWT', '2027-02-28');
        $limit = $this->actingAsUser($this->staff)->getJson('/api/loans/tenor-limit')->assertOk()->json('data');
        $this->assertSame(3, $limit['max']);
        $this->assertTrue($limit['limitedByContract']);

        $this->apply(['tenor' => 4])->assertStatus(422)->assertJsonValidationErrors('tenor');
        $this->apply(['tenor' => 3])->assertCreated();

        // Jalur yang dipakai aplikasi (records) ikut dibatasi
        DB::table('records')->insert(['collection' => 'salaries', 'id' => 'staff@example.test', 'owner_email' => 'staff@example.test',
            'data' => json_encode(['id' => 'staff@example.test', 'email' => 'staff@example.test', 'salary' => 7000000]), 'created_at' => now(), 'updated_at' => now()]);
        $rec = ['email' => 'staff@example.test', 'status' => 'Pending', 'amount' => 3000000, 'tenor' => 4, 'paid' => 0];
        $this->putJson('/api/records/loans/LN-1', ['data' => $rec])->assertStatus(422);
        $this->putJson('/api/records/loans/LN-1', ['data' => ['tenor' => 3] + $rec])->assertOk();
    }

    public function test_permanent_employee_and_ended_contract(): void
    {
        $this->contract('PKWTT', '2026-12-31');
        $this->assertSame(12, $this->actingAsUser($this->staff)->getJson('/api/loans/tenor-limit')->json('data.max'));

        \App\Models\Contract::query()->delete();
        $this->contract('PKWT', '2026-12-01'); // tidak ada lagi tanggal gajian sebelum kontrak berakhir
        $this->assertSame(0, $this->getJson('/api/loans/tenor-limit')->json('data.max'));
        $this->apply(['tenor' => 1])->assertStatus(422)->assertJsonValidationErrors('tenor');
    }

    public function test_identity_and_status_are_set_by_the_server(): void
    {
        $res = $this->apply(['status' => 'approved', 'employee_name' => 'Orang Lain', 'hr_approval' => 'approved', 'approved_amount' => 1])->assertCreated();

        $loan = Loan::find($res->json('data.id'));
        $this->assertSame('pending', $loan->status);
        $this->assertSame('Staff Satu', $loan->employee_name);
        $this->assertSame('pending', $loan->hr_approval);
        $this->assertEquals(0, $loan->approved_amount);
        $this->assertSame($this->staff->id, $loan->user_id);
    }

    public function test_only_hr_and_finance_can_list_everything_and_owner_sees_own(): void
    {
        $this->apply()->assertCreated();
        $other = $this->makeUser('o@example.test', 'Staff', 'Sales');

        $this->actingAsUser($this->staff)->getJson('/api/loans')->assertStatus(403);
        $this->assertSame(1, $this->getJson('/api/loans/employee')->json('total'));
        $this->assertSame(0, $this->actingAsUser($other)->getJson('/api/loans/employee')->json('total'));
        $this->assertSame(1, $this->actingAsUser($this->hr)->getJson('/api/loans')->json('total'));
        $this->assertSame(1, $this->actingAsUser($this->fin)->getJson('/api/loans')->json('total'));
    }

    public function test_loans_are_protected_from_idor(): void
    {
        $id = $this->apply()->json('data.id');
        $other = $this->makeUser('o@example.test', 'Staff', 'Sales');

        $this->actingAsUser($other)->getJson("/api/loans/{$id}")->assertStatus(403);
        $this->getJson("/api/loans/{$id}/installments")->assertStatus(403);
        $this->putJson("/api/loans/{$id}", ['approved_amount' => 1])->assertStatus(403);
        $this->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertStatus(403);
        $this->deleteJson("/api/loans/{$id}")->assertStatus(403);
        $this->actingAsUser($this->staff)->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertStatus(403);
        $this->getJson("/api/loans/{$id}")->assertOk();
    }

    public function test_full_flow_hr_finance_c_level_then_manual_installments(): void
    {
        $id = $this->apply()->json('data.id');

        // C-level belum boleh sebelum HR & Finance
        $this->actingAsUser($this->ceo)->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertStatus(403);

        $this->actingAsUser($this->hr)->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertOk();
        $this->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertStatus(403); // sudah memberi keputusan

        $this->actingAsUser($this->fin)->putJson("/api/loans/{$id}/review", [
            'decision' => 'approved', 'approved_amount' => 6000000, 'disbursement_date' => '2026-12-01',
        ])->assertOk();
        $this->assertSame('pending', Loan::find($id)->status);
        Mail::assertNothingSent();

        $this->actingAsUser($this->ceo)->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])->assertOk();

        $loan = Loan::find($id);
        $this->assertSame('approved', $loan->status);
        $this->assertSame(6, $loan->installments()->count());
        $this->assertEquals(6000000, $loan->installments()->sum('amount'));
        $this->assertEquals(1000000, $loan->approved_installment);
        $this->assertSame('2027-01-01', $loan->installments()->first()->due_date->toDateString());
        Mail::assertSent(LoanDecisionMail::class, fn ($m) => $m->approved && $m->hasTo('staff@example.test'));

        // PIN-08: Finance mencatat cicilan manual; hanya Finance
        $this->actingAsUser($this->hr)->putJson("/api/loans/{$id}/installments/1", ['paid' => true])->assertStatus(403);
        $this->actingAsUser($this->fin)->putJson("/api/loans/{$id}/installments/1", ['paid' => true])->assertOk();
        $this->assertEquals(5000000, $loan->fresh()->remaining_balance);

        foreach (range(2, 6) as $n) {
            $this->putJson("/api/loans/{$id}/installments/{$n}", ['paid' => true])->assertOk();
        }
        $this->assertEquals(0, $loan->fresh()->remaining_balance);
        $this->assertNotNull($loan->fresh()->settled_at);
    }

    public function test_rejection_needs_reason_and_emails_it(): void
    {
        $id = $this->apply()->json('data.id');

        $this->actingAsUser($this->hr)->putJson("/api/loans/{$id}/review", ['decision' => 'rejected'])
            ->assertStatus(422)->assertJsonValidationErrors('notes');
        $this->putJson("/api/loans/{$id}/review", ['decision' => 'rejected', 'notes' => 'Melebihi 1x gaji'])->assertOk();

        $this->assertSame('rejected', Loan::find($id)->status);
        Mail::assertSent(LoanDecisionMail::class, fn ($m) => !$m->approved && $m->loan->rejection_reason === 'Melebihi 1x gaji');
    }

    public function test_cannot_review_own_loan_and_disbursement_date_is_required_for_contract(): void
    {
        $own = $this->actingAsUser($this->hr)->postJson('/api/loans', ['title' => 'x', 'reason' => 'y', 'amount' => 1000, 'tenor' => 1])->json('data.id');
        $this->putJson("/api/loans/{$own}/review", ['decision' => 'approved'])->assertStatus(403);

        $id = $this->apply()->json('data.id');
        $this->actingAsUser($this->hr)->putJson("/api/loans/{$id}/review", ['decision' => 'approved']);
        $this->actingAsUser($this->fin)->putJson("/api/loans/{$id}/review", ['decision' => 'approved']);
        $this->actingAsUser($this->ceo)->putJson("/api/loans/{$id}/review", ['decision' => 'approved'])
            ->assertStatus(422)->assertJsonValidationErrors('disbursement_date');
        $this->assertSame('pending', Loan::find($id)->status);
    }

    public function test_benefit_info_is_visible_to_every_employee(): void
    {
        $res = $this->actingAsUser($this->staff)->getJson('/api/loans/benefit-info')->assertOk();
        $this->assertSame(range(1, 12), $res->json('data.tenors')); // 1 s/d maxLoanTenor (bawaan 12)
    }

    public function test_sensitive_table_changes_are_logged_without_values(): void
    {
        $id = $this->apply()->json('data.id');
        $this->actingAsUser($this->hr)->getJson("/api/loans/{$id}")->assertOk();

        $this->assertDatabaseHas('activity_logs', ['table_name' => 'loans', 'record_id' => $id, 'action' => 'create']);
        $this->assertDatabaseHas('activity_logs', ['table_name' => 'loans', 'record_id' => $id, 'action' => 'read', 'user_id' => $this->hr->id]);

        $this->staff->employee->update(['nik' => '9999999999999999']);
        $log = \App\Models\ActivityLog::where('table_name', 'employees')->where('action', 'update')->latest('id')->first();
        $this->assertSame('***', $log->changes['nik']['new']);
    }
}
