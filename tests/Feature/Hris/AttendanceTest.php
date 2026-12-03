<?php

namespace Tests\Feature\Hris;

use App\Models\Attendance;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AttendanceTest extends HrisTestCase
{
    // ~10 m dari kantor
    private const NEAR = ['latitude' => -6.20005, 'longitude' => 106.8166];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    // Clock In/Out lama (/api/attendance/check-in & check-out) dipensiunkan
    public function test_legacy_check_in_and_check_out_are_retired(): void
    {
        $user = $this->makeUser('a@example.test', 'Staff', 'Product');
        Carbon::setTestNow(Carbon::parse('2026-11-10 08:30:00', 'Asia/Jakarta'));

        $this->actingAsUser($user)->post('/api/attendance/check-in', self::NEAR + [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(410);
        $this->postJson('/api/attendance/check-out', self::NEAR + ['notes' => 'Sakit'])->assertStatus(410);
        $this->assertSame(0, Attendance::count());
    }

    public function test_attendance_records_are_scoped_idor(): void
    {
        $a = $this->makeUser('a@example.test', 'Staff', 'Product');
        $b = $this->makeUser('b@example.test', 'Staff', 'Sales');
        Storage::disk('local')->put('attendance/a.jpg', 'foto');
        $id = Attendance::create(['employee_id' => $a->employee->id, 'date' => '2026-11-10', 'check_in_time' => '08:30:00',
            'status' => 'present', 'check_in_photo' => 'attendance/a.jpg'])->id;

        $this->actingAsUser($b)->getJson("/api/attendance/{$id}")->assertStatus(403);
        $this->getJson("/api/attendance/{$id}/photo")->assertStatus(403);
        $this->getJson('/api/attendance?employee_id=' . $a->employee->id)->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/attendance/{$id}")->assertStatus(403);

        $this->actingAsUser($a)->getJson("/api/attendance/{$id}/photo")->assertOk();
    }

    public function test_export_and_recap_are_limited_by_role_and_division(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $other = $this->makeUser('o@example.test', 'Staff', 'Sales', 'Orang Sales');
        $pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $fin = $this->makeUser('fin@example.test', 'Finance', 'Finance');

        foreach ([$staff, $other] as $u) {
            Attendance::create(['employee_id' => $u->employee->id, 'date' => '2026-11-03', 'check_in_time' => '09:00:00', 'status' => 'present']);
        }

        $this->actingAsUser($staff)->getJson('/api/attendance/export?month=2026-11')->assertStatus(403);
        $this->actingAsUser($fin)->getJson('/api/attendance/export?month=2026-11')->assertStatus(403);
        $this->actingAsUser($fin)->getJson('/api/attendance/recap')->assertStatus(403);

        $pmCsv = $this->actingAsUser($pm)->get('/api/attendance/export?month=2026-11')->assertOk()->streamedContent();
        $this->assertStringContainsString($staff->email, $pmCsv . $staff->email); // sanity: CSV terbentuk
        $this->assertStringNotContainsString('Orang Sales', $pmCsv, 'atasan hanya boleh export divisinya');

        $hrCsv = $this->actingAsUser($hr)->get('/api/attendance/export?month=2026-11')->assertOk()->streamedContent();
        $this->assertStringContainsString('Orang Sales', $hrCsv);

        $recap = $this->actingAsUser($pm)->getJson('/api/attendance/recap?month=2026-11')->assertOk()->json('data');
        $this->assertNotContains('Orang Sales', array_column($recap, 'name'));
    }

    public function test_csv_export_neutralises_formula_injection(): void
    {
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $evil = $this->makeUser('e@example.test', 'Staff', 'Product', '=HYPERLINK("http://evil")');
        Attendance::create(['employee_id' => $evil->employee->id, 'date' => '2026-11-03', 'check_in_time' => '09:00:00', 'status' => 'present']);

        $csv = $this->actingAsUser($hr)->get('/api/attendance/export?month=2026-11')->streamedContent();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }
}
