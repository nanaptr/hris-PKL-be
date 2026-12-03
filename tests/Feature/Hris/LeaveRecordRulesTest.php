<?php

namespace Tests\Feature\Hris;

use App\Models\User;
use App\Support\AppSettings;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LeaveRecordRulesTest extends HrisTestCase
{
    private $staff;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00', 'Asia/Jakarta')); // Rabu
        AppSettings::update(['leaveNoticeDays' => 5, 'maxLeavePerRequest' => 3, 'defaultLeaveQuota' => 14]);
    }

    private function send(string $type, string $start, string $end, array $over = [], ?string $id = null)
    {
        $id = $id ?? 'LV-' . (++$this->n);

        return $this->actingAsUser($this->staff)->putJson("/api/records/leaves/{$id}", ['data' => array_merge([
            'email' => 's@example.test', 'name' => 'S', 'leaveType' => $type, 'title' => $type, 'days' => 1,
            'period' => "{$start} — {$end}", 'startDate' => $start, 'endDate' => $end, 'status' => 'Pending', 'reason' => 'Keperluan',
        ], $over)]);
    }

    private function stored(string $id): array
    {
        return json_decode(DB::table('records')->where(['collection' => 'leaves', 'id' => $id])->value('data'), true);
    }

    public function test_annual_leave_needs_five_days_notice_but_sick_leave_does_not(): void
    {
        $this->send('Cuti Tahunan', '2026-11-20', '2026-11-20')->assertStatus(422)->assertSee('minimal H-5', false);
        $this->send('Cuti Tahunan', '2026-11-23', '2026-11-23', [], 'ok')->assertOk(); // Senin, tepat H-5
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', [], 'sick-today')->assertOk();
        $this->send('Cuti Sakit', '2026-11-17', '2026-11-17', [], 'sick-yesterday')->assertOk();
    }

    public function test_leave_cannot_start_or_end_on_a_day_off_and_days_are_counted_by_the_server(): void
    {
        $this->send('Cuti Sakit', '2026-11-21', '2026-11-21')->assertStatus(422)->assertSee('hari libur', false); // Sabtu
        $this->send('Cuti Tahunan', '2026-11-27', '2026-11-29')->assertStatus(422)->assertSee('hari libur', false); // berakhir Minggu
        DB::table('holidays')->insert(['date' => '2026-12-01', 'name' => 'Libur Uji', 'type' => 'nasional', 'created_at' => now(), 'updated_at' => now()]);
        $this->send('Cuti Tahunan', '2026-12-01', '2026-12-01')->assertStatus(422)->assertSee('hari libur', false);

        // Jumat s/d Rabu: Sabtu, Minggu, dan libur 1 Des tidak dihitung -> 3 hari (klien mengirim 99)
        $this->send('Cuti Tahunan', '2026-11-27', '2026-12-02', ['days' => 99], 'range')->assertOk();
        $this->assertSame(3, $this->stored('range')['days']);
    }

    public function test_pending_leave_reduces_the_balance_and_cancelling_restores_it(): void
    {
        $this->send('Cuti Tahunan', '2026-11-25', '2026-11-27', [], 'a')->assertOk(); // Rab-Jum = 3 hari
        $this->assertSame(11, (int) DB::table('employees')->where('user_id', $this->staff->id)->value('sisa_cuti'));

        $this->send('Cuti Tahunan', '2026-11-25', '2026-11-27', ['status' => 'Cancelled'], 'a')->assertOk();
        $this->assertSame(14, (int) DB::table('employees')->where('user_id', $this->staff->id)->value('sisa_cuti'));

        // Cuti sakit tidak memotong kuota tahunan
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', [], 'sick')->assertOk();
        $this->assertSame(14, (int) DB::table('employees')->where('user_id', $this->staff->id)->value('sisa_cuti'));
    }

    public function test_annual_leave_cannot_exceed_the_limit_or_the_remaining_balance(): void
    {
        $this->send('Cuti Tahunan', '2026-11-23', '2026-11-26')->assertStatus(422)->assertSee('maksimal 3 hari', false);

        AppSettings::update(['defaultLeaveQuota' => 4]);
        $this->send('Cuti Tahunan', '2026-11-23', '2026-11-25', [], 'first')->assertOk(); // 3 hari, sisa 1
        $this->send('Cuti Tahunan', '2026-11-30', '2026-12-01')->assertStatus(422)->assertSee('tidak cukup', false);
        $this->send('Cuti Tahunan', '2026-11-30', '2026-11-30', [], 'fits')->assertOk();
    }

    public function test_owner_cannot_edit_a_submitted_leave_and_can_only_cancel_while_pending(): void
    {
        $this->send('Cuti Tahunan', '2026-11-25', '2026-11-25', [], 'x')->assertOk();
        // Mengubah tanggal/jumlah hari setelah terkirim: diabaikan (isi lama dipertahankan)
        $this->send('Cuti Tahunan', '2026-12-01', '2026-12-04', ['days' => 4], 'x')->assertOk();
        $this->assertSame(['2026-11-25', 1], [$this->stored('x')['startDate'], $this->stored('x')['days']]);

        $this->send('Cuti Tahunan', '2026-11-25', '2026-11-25', ['status' => 'Cancelled'], 'x')->assertOk();
        $this->assertSame('Cancelled', $this->stored('x')['status']);

        // Sudah disetujui final: pemohon tidak bisa membatalkan sendiri
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', [], 'y')->assertOk();
        $d = $this->stored('y');
        $d['status'] = 'ACC HR Final';
        DB::table('records')->where(['collection' => 'leaves', 'id' => 'y'])->update(['data' => json_encode($d)]);
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', ['status' => 'Cancelled'], 'y')->assertStatus(422);
    }

    public function test_doctor_note_is_stored_privately_and_visible_only_to_allowed_people(): void
    {
        Storage::fake('local');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $pm = User::where('email', 'pm@example.test')->first();
        $other = $this->makeUser('o@example.test', 'Staff', 'Sales');
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', [], 'sick')->assertOk();

        $pdf = UploadedFile::fake()->create('surat-dokter.pdf', 200, 'application/pdf');
        $this->actingAsUser($other)->post('/api/records/leaves/sick/attachment', ['file' => $pdf], ['Accept' => 'application/json'])->assertStatus(403);
        $this->actingAsUser($this->staff)->post('/api/records/leaves/sick/attachment', ['file' => UploadedFile::fake()->create('besar.pdf', 3000, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
        $this->actingAsUser($this->staff)->post('/api/records/leaves/sick/attachment', ['file' => $pdf], ['Accept' => 'application/json'])->assertOk();

        $r = $this->stored('sick');
        $this->assertSame('surat-dokter.pdf', $r['attachment']);
        Storage::disk('local')->assertExists($r['attachmentPath']);

        foreach ([$this->staff, $hr, $pm] as $u) {
            $this->actingAsUser($u)->get('/api/records/leaves/sick/attachment')->assertOk();
        }
        $this->actingAsUser($other)->getJson('/api/records/leaves/sick/attachment')->assertStatus(403);
        // Lampiran tidak bisa diganti lewat penyimpanan record biasa
        $this->send('Cuti Sakit', '2026-11-18', '2026-11-18', ['attachment' => 'palsu.pdf', 'attachmentPath' => 'x'], 'sick')->assertOk();
        $this->assertSame('surat-dokter.pdf', $this->stored('sick')['attachment']);
    }
}
