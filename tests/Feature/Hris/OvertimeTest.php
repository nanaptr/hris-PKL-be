<?php

namespace Tests\Feature\Hris;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Lembur hanya lewat form lembur (records 'overtime'): karyawan mengajukan, atasan/PM divisinya memutuskan
class OvertimeTest extends HrisTestCase
{
    private $staff;
    private $pm;
    private $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $this->pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        $this->hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'Asia/Jakarta')); // Rabu
    }

    private function req(array $over = []): array
    {
        return array_merge(['email' => 's@example.test', 'name' => 'S', 'department' => 'Product', 'date' => '2026-11-18',
            'start' => '18:00', 'end' => '20:30', 'task' => 'Deploy rilis 2.3 ke produksi'], $over);
    }

    private function send($user, string $id, array $data)
    {
        return $this->actingAsUser($user)->putJson("/api/records/overtime/{$id}", ['data' => $data]);
    }

    private function stored(string $id): array
    {
        return json_decode(DB::table('records')->where(['collection' => 'overtime', 'id' => $id])->value('data'), true);
    }

    public function test_employee_submits_and_the_server_sets_status_hours_and_approvers(): void
    {
        $this->send($this->staff, '1', $this->req(['status' => 'Approved', 'hours' => 99, 'approverEmails' => ['s@example.test']]))->assertOk();
        $r = $this->stored('1');
        $this->assertSame('Pending', $r['status']);
        $this->assertSame(150, $r['minutes']);
        $this->assertEquals(2.5, $r['hours']);
        $this->assertSame(['pm@example.test'], $r['approverEmails']);
        $this->assertSame('Atasan', $r['approverRole']);
        $this->assertSame('Hari kerja', $r['dayType']);
        $this->assertDatabaseHas('approval_logs', ['subject_type' => 'Overtime', 'subject_ref' => '1', 'action' => 'submitted']);
        $this->getJson('/api/sync/state')->assertOk()->assertJsonStructure(['data' => ['overtime']]);
    }

    public function test_form_rules(): void
    {
        $this->send($this->staff, '1', $this->req(['start' => '17:00', 'end' => '19:00']))->assertStatus(422)->assertSee('di luar jam kerja', false);
        $this->send($this->staff, '1', $this->req(['start' => '20:00', 'end' => '19:00']))->assertStatus(422)->assertSee('minimal 30 menit', false);
        $this->send($this->staff, '1', $this->req(['task' => 'Kerja']))->assertStatus(422)->assertSee('Uraian', false);
        $this->send($this->staff, '1', $this->req(['date' => '2026-11-10']))->assertStatus(422)->assertSee('paling lambat 7 hari', false);
        $this->send($this->staff, '1', $this->req(['date' => '2026-12-19']))->assertStatus(422)->assertSee('paling cepat 30 hari', false);
        $this->send($this->staff, '1', $this->req(['date' => '18-11-2026']))->assertStatus(422);
        // Seseorang tidak bisa mengajukan lembur atas nama orang lain
        $this->send($this->staff, '1', $this->req(['email' => 'pm@example.test']))->assertStatus(403);

        // Akhir pekan dan hari libur: boleh di jam kerja
        $this->send($this->staff, '2', $this->req(['date' => '2026-11-21', 'start' => '09:00', 'end' => '13:00']))->assertOk();
        $this->assertSame('Akhir pekan', $this->stored('2')['dayType']);
        DB::table('holidays')->insert(['date' => '2026-11-19', 'name' => 'Libur Contoh', 'type' => 'nasional']);
        $this->send($this->staff, '3', $this->req(['date' => '2026-11-19', 'start' => '09:00', 'end' => '12:00']))->assertOk();
        $this->assertSame('Hari libur (Libur Contoh)', $this->stored('3')['dayType']);

        // Satu pengajuan aktif per tanggal; setelah dibatalkan boleh mengajukan lagi
        $this->send($this->staff, '4', $this->req())->assertOk();
        $this->send($this->staff, '5', $this->req(['start' => '21:00', 'end' => '22:00']))->assertStatus(422)->assertSee('Sudah ada pengajuan', false);
        $this->send($this->staff, '4', ['status' => 'Cancelled'] + $this->req())->assertOk();
        $this->send($this->staff, '5', $this->req(['start' => '21:00', 'end' => '22:00']))->assertOk();
    }

    public function test_only_the_division_approver_decides(): void
    {
        $this->send($this->staff, '1', $this->req())->assertOk();

        $this->send($this->staff, '1', ['status' => 'Approved'] + $this->req())->assertStatus(403);          // menyetujui sendiri
        $this->send($this->hr, '1', ['status' => 'Approved'] + $this->req())->assertStatus(403);             // divisi punya atasan
        $other = $this->makeUser('pm2@example.test', 'Product Manager', 'Sales');
        $this->send($other, '1', ['status' => 'Approved'] + $this->req())->assertStatus(403);                // atasan divisi lain

        $this->send($this->pm, '1', ['status' => 'Approved', 'end' => '23:00'] + $this->req())->assertOk();
        $r = $this->stored('1');
        $this->assertSame('Approved', $r['status']);
        $this->assertSame('20:30', $r['end'], 'penyetuju tidak bisa mengubah isi pengajuan');
        $this->assertSame('pm@example.test', $r['reviewedByEmail']);
        $this->assertDatabaseHas('approval_logs', ['subject_type' => 'Overtime', 'subject_ref' => '1', 'to_status' => 'Approved', 'actor_user_id' => $this->pm->id]);

        $this->send($this->pm, '1', ['status' => 'Rejected', 'reviewNote' => 'Salah klik'] + $this->req())->assertStatus(422)->assertSee('sudah diproses', false);
        $this->send($this->staff, '1', ['status' => 'Cancelled'] + $this->req())->assertStatus(403);         // sudah disetujui
    }

    public function test_rejection_needs_a_reason_and_owner_cannot_edit(): void
    {
        $this->send($this->staff, '1', $this->req())->assertOk();
        $this->send($this->staff, '1', $this->req(['end' => '23:30', 'task' => 'Diubah setelah diajukan']))->assertOk();
        $this->assertSame('20:30', $this->stored('1')['end']);

        $this->send($this->pm, '1', ['status' => 'Rejected'] + $this->req())->assertStatus(422)->assertSee('Alasan penolakan', false);
        $this->send($this->pm, '1', ['status' => 'Rejected', 'reviewNote' => 'Tidak ada tugas lembur'] + $this->req())->assertOk();
        $this->assertSame('Tidak ada tugas lembur', $this->stored('1')['reviewNote']);
    }

    public function test_division_without_an_approver_goes_to_hr(): void
    {
        $fin = $this->makeUser('f@example.test', 'Finance', 'Finance');
        $this->send($fin, '1', $this->req(['email' => 'f@example.test']))->assertOk();
        $this->assertSame('HR', $this->stored('1')['approverRole']);
        $this->assertSame(['hr@example.test'], $this->stored('1')['approverEmails']);

        $this->send($this->pm, '1', ['status' => 'Approved'] + $this->req(['email' => 'f@example.test']))->assertStatus(403);
        $this->send($this->hr, '1', ['status' => 'Approved'] + $this->req(['email' => 'f@example.test']))->assertOk();

        // Karyawan hanya melihat lemburnya sendiri; HR melihat semua untuk rekap
        $this->send($this->staff, '2', $this->req())->assertOk();
        $this->actingAsUser($this->staff)->getJson('/api/records/overtime')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAsUser($this->hr)->getJson('/api/records/overtime')->assertOk()->assertJsonCount(2, 'data');
    }
}
