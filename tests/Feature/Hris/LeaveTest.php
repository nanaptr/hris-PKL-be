<?php

namespace Tests\Feature\Hris;

use App\Mail\LeaveDecisionMail;
use App\Models\Attendance;
use App\Models\Cuti;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class LeaveTest extends HrisTestCase
{
    private $staff;
    private $pm;
    private $hr;
    private $ceo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00', 'Asia/Jakarta')); // Senin

        $this->staff = $this->makeUser('staff@example.test', 'Staff', 'Product', 'Staff Satu');
        $this->pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        $this->hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $this->ceo = $this->makeUser('ceo@example.test', 'CEO', 'Admin');
    }

    private function payload(array $override = []): array
    {
        // 2026-11-17 (Selasa) = 6 hari kerja dari 2026-11-09
        return $override + [
            'judul' => 'Liburan keluarga', 'keterangan' => 'Acara keluarga', 'type' => 'tahunan',
            'tanggal_mulai_cuti' => '2026-11-17', 'tanggal_selesai_cuti' => '2026-11-19',
        ];
    }

    private function submit(array $override = [])
    {
        return $this->actingAsUser($this->staff)->postJson('/api/cuti', $this->payload($override));
    }

    public function test_annual_leave_is_limited_to_three_working_days(): void
    {
        $this->submit(['tanggal_selesai_cuti' => '2026-11-20'])->assertStatus(422)->assertJsonValidationErrors('tanggal_cuti');
        $this->submit()->assertCreated();
    }

    public function test_annual_leave_must_be_requested_five_working_days_ahead(): void
    {
        // 2026-11-13 hanya 4 hari kerja dari 2026-11-09
        $this->submit(['tanggal_mulai_cuti' => '2026-11-13', 'tanggal_selesai_cuti' => '2026-11-13'])
            ->assertStatus(422)->assertJsonValidationErrors('tanggal_cuti');
        // tepat H-5 = 2026-11-16
        $this->submit(['tanggal_mulai_cuti' => '2026-11-16', 'tanggal_selesai_cuti' => '2026-11-16'])->assertCreated();
    }

    public function test_client_cannot_set_status_or_employee(): void
    {
        $other = $this->makeUser('x@example.test', 'Staff', 'Sales');

        $res = $this->submit(['status' => 'approved', 'id_karyawan' => $other->employee->id])->assertCreated();

        $this->assertSame('pending', $res->json('data.status'));
        $this->assertSame($this->staff->employee->id, $res->json('data.id_karyawan'));
    }

    public function test_pending_requests_reserve_balance(): void
    {
        $this->staff->employee->update(['sisa_cuti' => 3]);
        $this->submit()->assertCreated();                     // 3 hari
        $this->submit(['tanggal_mulai_cuti' => '2026-11-24', 'tanggal_selesai_cuti' => '2026-11-24'])
            ->assertStatus(422);                              // saldo tersedia 0
    }

    public function test_sick_leave_needs_doctor_note_and_has_no_day_limit_or_deduction(): void
    {
        $range = ['type' => 'sakit', 'tanggal_mulai_cuti' => '2026-11-02', 'tanggal_selesai_cuti' => '2026-11-13'];

        $this->submit($range)->assertStatus(422)->assertJsonValidationErrors('attachment');

        $res = $this->submit($range + ['attachment' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')])
            ->assertCreated();
        $this->assertFalse(array_key_exists('attachment_path', $res->json('data')));

        $id = $res->json('data.id');
        $this->actingAsUser($this->pm)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertOk();
        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertOk();

        $this->assertSame(12, $this->staff->employee->fresh()->sisa_cuti, 'cuti sakit tidak memotong kuota (CUT-15)');
    }

    public function test_two_level_approval_deducts_balance_and_emails(): void
    {
        $id = $this->submit()->assertCreated()->json('data.id');
        $this->assertSame('head', Cuti::find($id)->approval_stage);

        // karyawan tidak bisa, HR tidak bisa melompati atasan
        $this->actingAsUser($this->staff)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertStatus(403);
        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertStatus(403);
        $this->assertSame(1, $this->actingAsUser($this->pm)->getJson('/api/admin/cuti/queue')->json('pagination.total'));

        $this->actingAsUser($this->pm)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertOk();
        $cuti = Cuti::find($id);
        $this->assertSame('pending', $cuti->status);
        $this->assertSame('hr', $cuti->approval_stage);
        Mail::assertNothingSent();

        // atasan tidak bisa final
        $this->actingAsUser($this->pm)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertStatus(403);

        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertOk();

        $this->assertSame('approved', Cuti::find($id)->status);
        $this->assertSame(9, $this->staff->employee->fresh()->sisa_cuti);
        Mail::assertSent(LeaveDecisionMail::class, fn ($m) => $m->hasTo('staff@example.test') && $m->approved);
        $this->assertDatabaseHas('attendances', ['employee_id' => $this->staff->employee->id, 'status' => 'cuti', 'date' => '2026-11-17 00:00:00']);
        $this->assertDatabaseCount('approval_logs', 3); // submitted, approved_by_head, approved_final

        // approve ulang tidak memotong saldo dua kali
        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertStatus(403);
        $this->assertSame(9, $this->staff->employee->fresh()->sisa_cuti);
    }

    public function test_rejection_requires_reason_and_emails_it_without_touching_balance(): void
    {
        $id = $this->submit()->json('data.id');

        $this->actingAsUser($this->pm)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'rejected'])
            ->assertStatus(422)->assertJsonValidationErrors('notes');

        $this->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'rejected', 'notes' => 'Deadline proyek'])->assertOk();

        $this->assertSame('rejected', Cuti::find($id)->status);
        $this->assertSame(12, $this->staff->employee->fresh()->sisa_cuti);
        Mail::assertSent(LeaveDecisionMail::class, fn ($m) => !$m->approved && $m->cuti->approval_notes === 'Deadline proyek');
    }

    public function test_hr_cancelling_an_approved_leave_restores_balance(): void
    {
        $id = $this->submit()->json('data.id');
        $this->actingAsUser($this->pm)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved']);
        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved']);
        $this->assertSame(9, $this->staff->employee->fresh()->sisa_cuti);

        $this->actingAsUser($this->staff)->deleteJson("/api/cuti/{$id}")->assertStatus(403); // sudah approved
        $this->actingAsUser($this->hr)->deleteJson("/api/cuti/{$id}")->assertOk();

        $this->assertSame(12, $this->staff->employee->fresh()->sisa_cuti);
        $this->assertSame(0, Attendance::where('status', 'cuti')->count());
    }

    public function test_hr_leave_is_approved_by_c_level(): void
    {
        $id = $this->actingAsUser($this->hr)->postJson('/api/cuti', $this->payload())->assertCreated()->json('data.id');

        $this->actingAsUser($this->hr)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertStatus(403);
        $this->actingAsUser($this->ceo)->putJson("/api/admin/cuti/{$id}/approval", ['status' => 'approved'])->assertOk();
        $this->assertSame('approved', Cuti::find($id)->status);
    }

    public function test_leave_records_are_protected_from_idor(): void
    {
        $id = $this->submit()->json('data.id');
        $other = $this->makeUser('o@example.test', 'Staff', 'Sales');

        $this->actingAsUser($other)->getJson("/api/cuti/{$id}")->assertStatus(403);
        $this->putJson("/api/cuti/{$id}", ['keterangan' => 'diubah'])->assertStatus(403);
        $this->deleteJson("/api/cuti/{$id}")->assertStatus(403);
        $this->getJson('/api/cuti/employee/' . $this->staff->employee->id)->assertStatus(403);
        $this->getJson("/api/cuti/division/{$this->divisions['Product']}/{$this->pm->id}")->assertStatus(403);
        $this->getJson('/api/reports/cuti')->assertStatus(403);
        $this->getJson('/api/reports/cuti/export')->assertStatus(403);
        $this->assertSame(0, $this->getJson('/api/cuti')->json('pagination.total'));

        $this->actingAsUser($this->pm)->getJson("/api/cuti/{$id}")->assertOk();
    }

    public function test_leave_reports_are_division_scoped_for_atasan_and_exportable_as_csv(): void
    {
        $this->submit()->assertCreated();
        $this->actingAsUser($this->makeUser('o@example.test', 'Staff', 'Sales', 'Orang Sales'))
            ->postJson('/api/cuti', $this->payload())->assertCreated();

        $csv = $this->actingAsUser($this->pm)->get('/api/reports/cuti/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('Staff Satu', $csv);
        $this->assertStringNotContainsString('Orang Sales', $csv);

        $this->assertStringContainsString('Orang Sales', $this->actingAsUser($this->hr)->get('/api/reports/cuti/export')->streamedContent());
    }

    public function test_collective_leave_reduces_every_balance_and_is_hr_only(): void
    {
        $this->actingAsUser($this->staff)->postJson('/api/admin/collective-leaves', ['date' => '2026-12-24', 'name' => 'Cuti Bersama'])->assertStatus(403);

        $this->actingAsUser($this->hr)->postJson('/api/admin/collective-leaves', ['date' => '2026-12-24', 'name' => 'Cuti Bersama'])->assertCreated();
        $this->assertSame(11, $this->staff->employee->fresh()->sisa_cuti);
        $this->assertSame(11, $this->ceo->employee->fresh()->sisa_cuti);

        $this->postJson('/api/admin/collective-leaves', ['date' => '2026-12-26', 'name' => 'Sabtu'])->assertStatus(422); // akhir pekan
    }

    public function test_balance_endpoint_and_december_warning_and_template(): void
    {
        $res = $this->actingAsUser($this->staff)->getJson('/api/cuti/my-cuti')->assertOk();
        $this->assertSame(12, $res->json('data.sisa_cuti'));
        $this->assertNull($res->json('data.warning'));

        Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00', 'Asia/Jakarta'));
        $this->assertNotNull($this->getJson('/api/cuti/my-cuti')->json('data.warning'));

        $this->get('/api/cuti/template-email')->assertOk()->assertHeader('content-disposition');
    }

    public function test_only_hr_can_change_leave_balances(): void
    {
        $this->actingAsUser($this->staff)->putJson('/api/employees/sisa-cuti/' . $this->staff->employee->id, ['sisa_cuti' => 99])->assertStatus(403);
        $this->actingAsUser($this->hr)->putJson('/api/employees/sisa-cuti/' . $this->staff->employee->id, ['sisa_cuti' => 10])->assertOk();
    }

    public function test_reset_command_forfeits_unused_leave(): void
    {
        $this->staff->employee->update(['sisa_cuti' => 2]);
        $this->artisan('cuti:reset-cuti')->assertSuccessful();
        // Sisa tahun lalu hangus; kembali ke kuota tahunan penuh dari Pengaturan (bawaan 14 hari)
        $this->assertSame(\App\Support\AppSettings::all()['defaultLeaveQuota'], $this->staff->employee->fresh()->sisa_cuti);
    }
}
