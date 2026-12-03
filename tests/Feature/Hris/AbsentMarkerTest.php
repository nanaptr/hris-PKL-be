<?php

namespace Tests\Feature\Hris;

use App\Models\Position;
use App\Support\AbsentMarker;
use App\Support\AppSettings;
use App\Support\PayrollService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AbsentMarkerTest extends HrisTestCase
{
    private $staff;
    private $hr;
    private int $n = 0;
    private int $photoSeed = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->positions['Admin'] = Position::create(['name' => 'Admin'])->id;
        $this->staff = $this->makeUser('s@example.test', 'Staff', 'Product', 'Staf Satu');
        $this->hr = $this->makeUser('hr@example.test', 'HR', 'HR', 'Orang HR');
        $this->makeUser('admin@example.test', 'Admin', 'Admin', 'Admin');
        $this->at('2026-11-11 10:00:00'); // Rabu
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function at(string $t): void
    {
        Carbon::setTestNow(Carbon::parse($t, 'Asia/Jakarta'));
    }

    /** Tanggal Alfa milik $email (Y-m-d, urut). */
    private function alfa(string $email): array
    {
        $out = [];
        foreach (DB::table('records')->where(['collection' => 'attendance', 'owner_email' => $email])->pluck('data') as $j) {
            $d = json_decode($j, true);
            if (!empty($d['isSystemAbsent'])) {
                $out[] = Carbon::createFromFormat('d M Y', $d['rawDate'])->toDateString();
            }
        }
        sort($out);

        return $out;
    }

    private function leave(string $start, string $end, string $type = 'Cuti Sakit', array $over = [], ?string $id = null)
    {
        $id = $id ?? 'LV-' . (++$this->n);

        return $this->actingAsUser($this->staff)->putJson("/api/records/leaves/{$id}", ['data' => array_merge([
            'email' => 's@example.test', 'name' => 'S', 'leaveType' => $type, 'title' => $type, 'days' => 1,
            'period' => "{$start} — {$end}", 'startDate' => $start, 'endDate' => $end, 'status' => 'Pending', 'reason' => 'Sakit',
        ], $over)]);
    }

    private function setLeaveStatus(string $id, string $status): void
    {
        $d = json_decode(DB::table('records')->where(['collection' => 'leaves', 'id' => $id])->value('data'), true);
        $d['status'] = $status;
        DB::table('records')->where(['collection' => 'leaves', 'id' => $id])->update(['data' => json_encode($d)]);
    }

    public function test_workdays_without_clock_in_or_leave_become_alfa_from_1_november(): void
    {
        DB::table('holidays')->insert(['date' => '2026-11-04', 'name' => 'Libur Uji', 'type' => 'nasional', 'created_at' => now(), 'updated_at' => now()]);
        $r = AbsentMarker::reconcile();

        // 1 Nov Minggu; 2-6 & 9-10 hari kerja, 4 Nov libur; hari ini (11 Nov) belum dicatat
        $this->assertSame(['2026-11-02', '2026-11-03', '2026-11-05', '2026-11-06', '2026-11-09', '2026-11-10'], $this->alfa('s@example.test'));
        $this->assertSame([], $this->alfa('admin@example.test'), 'Admin tidak memakai absensi');
        $this->assertSame(12, $r['created']); // staf + HR

        $d = json_decode(DB::table('records')->where(['collection' => 'attendance', 'id' => 'alfa-' . $this->staff->employee_id . '-20261102'])->value('data'), true);
        $this->assertSame('Absent', $d['status']);
        $this->assertSame('—', $d['clockIn']);
        $this->assertSame('Staf Satu', $d['name']);
        $this->assertSame('02 Nov 2026', $d['rawDate']);
        $this->assertSame('absent', DB::table('attendances')->where(['employee_id' => $this->staff->employee_id, 'date' => '2026-11-02'])->value('status'));

        // Idempoten; jadwal 23:59 (--today) ikut mencatat hari ini
        $this->assertSame(['created' => 0, 'removed' => 0], AbsentMarker::reconcile());
        $this->at('2026-11-11 23:59:00');
        $this->artisan('attendance:mark-absent --today')->assertSuccessful();
        $this->assertContains('2026-11-11', $this->alfa('s@example.test'));
    }

    public function test_join_date_and_inactive_accounts(): void
    {
        DB::table('employees')->where('id', $this->staff->employee_id)->update(['join_date' => '2026-11-06']);
        AbsentMarker::reconcile();
        $this->assertSame(['2026-11-06', '2026-11-09', '2026-11-10'], $this->alfa('s@example.test'));

        // Dinonaktifkan HR: Alfa-nya dicabut (akun nonaktif tidak dihitung tidak hadir)
        $this->actingAsUser($this->hr)->putJson('/api/records/employeeMeta/s@example.test', ['data' => ['email' => 's@example.test', 'status' => 'Inactive']])->assertOk();
        $this->assertSame([], $this->alfa('s@example.test'));
    }

    public function test_pending_or_approved_leave_excuses_but_rejected_or_cancelled_does_not(): void
    {
        AbsentMarker::reconcile();
        $this->assertContains('2026-11-09', $this->alfa('s@example.test'));

        // Cuti sakit diajukan belakangan untuk 9-10 Nov: Alfa langsung dicabut walau masih menunggu
        $this->leave('2026-11-09', '2026-11-10', 'Cuti Sakit', [], 'sick')->assertOk();
        $this->assertSame(['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'], $this->alfa('s@example.test'));

        // Dibatalkan pemohon -> Alfa lagi
        $this->leave('2026-11-09', '2026-11-10', 'Cuti Sakit', ['status' => 'Cancelled'], 'sick')->assertOk();
        $this->assertContains('2026-11-09', $this->alfa('s@example.test'));
        $this->assertContains('2026-11-10', $this->alfa('s@example.test'));

        // Ditolak -> Alfa; disetujui final -> bebas
        $this->leave('2026-11-05', '2026-11-05', 'Cuti Sakit', [], 'sick2')->assertOk();
        $this->assertNotContains('2026-11-05', $this->alfa('s@example.test'));
        $this->setLeaveStatus('sick2', 'Rejected');
        AbsentMarker::reconcile('s@example.test');
        $this->assertContains('2026-11-05', $this->alfa('s@example.test'));
        $this->setLeaveStatus('sick2', 'ACC HR Final');
        AbsentMarker::reconcile('s@example.test');
        $this->assertNotContains('2026-11-05', $this->alfa('s@example.test'));
    }

    public function test_holiday_added_or_removed_updates_alfa_immediately(): void
    {
        $this->positions['Admin'] ??= Position::create(['name' => 'Admin'])->id;
        $admin = \App\Models\User::where('email', 'admin@example.test')->first();
        AbsentMarker::reconcile();
        $this->actingAsUser($admin)->postJson('/api/holidays', ['date' => '2026-11-03', 'name' => 'Libur Baru', 'type' => 'nasional'])->assertOk();
        $this->assertNotContains('2026-11-03', $this->alfa('s@example.test'));
        $this->actingAsUser($admin)->deleteJson('/api/holidays/2026-11-03')->assertOk();
        $this->assertContains('2026-11-03', $this->alfa('s@example.test'));
    }

    public function test_alfa_does_not_block_clock_in_and_cannot_be_edited_by_owner(): void
    {
        $this->at('2026-11-11 23:59:00');
        AbsentMarker::reconcile(null, true);
        $this->assertContains('2026-11-11', $this->alfa('s@example.test'));
        $alfaId = 'alfa-' . $this->staff->employee_id . '-20261111';

        // Pemilik mencoba mengubah catatan Alfa: diabaikan, isi tetap
        $this->actingAsUser($this->staff)->putJson("/api/records/attendance/{$alfaId}", ['data' => ['email' => 's@example.test', 'rawDate' => '11 Nov 2026', 'status' => 'Present', 'clockIn' => '08:00']])
            ->assertOk()->assertJson(['ignored' => true]);
        $this->assertSame('Absent', json_decode(DB::table('records')->where('id', $alfaId)->value('data'), true)['status']);

        // Clock In di hari itu tetap bisa, dan Alfa hari itu tergantikan
        $s = AppSettings::all();
        $this->actingAsUser($this->staff)->putJson('/api/records/attendance/c1', ['data' => [
            'email' => 's@example.test', 'rawDate' => '11 Nov 2026', 'date' => '11 Nov 2026', 'clockIn' => '23:59', 'clockOut' => '—',
            'isWithinRadius' => true, 'isOutside' => false, 'outsideReason' => '', 'lateReason' => 'Uji', 'photo' => $this->selfie(++$this->photoSeed),
            'remark' => '', 'status' => 'Late', 'latitude' => (float) $s['officeLat'], 'longitude' => (float) $s['officeLng'],
        ]])->assertOk();
        $this->assertNotContains('2026-11-11', $this->alfa('s@example.test'));
        $this->assertNull(DB::table('records')->where('id', $alfaId)->value('id'));
        AbsentMarker::reconcile(null, true);
        $this->assertNotContains('2026-11-11', $this->alfa('s@example.test'), 'hari dengan Clock In tidak dicatat Alfa lagi');
    }

    public function test_payroll_absent_days_follow_the_same_rule(): void
    {
        $this->leave('2026-11-09', '2026-11-09', 'Cuti Sakit', [], 'sick')->assertOk(); // menunggu: bebas alpa
        AbsentMarker::reconcile();
        $emp = DB::table('employees')->join('users', 'users.id', '=', 'employees.user_id')
            ->where('employees.id', $this->staff->employee_id)->first(['employees.id', 'employees.join_date', 'users.email']);
        $auto = PayrollService::absentDaysAuto($emp, Carbon::parse('2026-11-01', 'Asia/Jakarta'));
        $this->assertSame((float) count($this->alfa('s@example.test')), $auto);
        $this->assertSame(6.0, $auto); // 2,3,4,5,6,10 Nov
    }
}
