<?php

namespace Tests\Feature\Hris;

// Pengaturan Sistem: hanya Admin yang menyimpan, isian divalidasi, dan aturan presensi tetap tidak bisa diubah
class SettingsRulesTest extends HrisTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->positions['Admin'] = \App\Models\Position::create(['name' => 'Admin'])->id;
    }

    public function test_only_admin_can_save_and_values_are_validated(): void
    {
        $admin = $this->makeUser('adm@example.test', 'Admin', 'Admin');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');

        $this->actingAsUser($hr)->putJson('/api/settings', ['workRadius' => 80])->assertStatus(403);

        $this->actingAsUser($admin)->putJson('/api/settings', ['workRadius' => 80, 'prorateByJoinDate' => false])->assertOk();
        $data = $this->getJson('/api/settings')->assertOk()->json('data');
        $this->assertSame(80, $data['workRadius']);
        $this->assertFalse($data['prorateByJoinDate']);
        $this->assertSame(80, config('hris.office.radius_meters'));

        $this->putJson('/api/settings', ['prorateDaysPerMonth' => 9])->assertStatus(422);
        $this->putJson('/api/settings', ['workStartTime' => '25:00'])->assertStatus(422);
    }

    public function test_attendance_rules_are_locked_and_cannot_be_changed(): void
    {
        $admin = $this->makeUser('adm@example.test', 'Admin', 'Admin');

        $this->actingAsUser($admin)->putJson('/api/settings', ['requireSelfiePhoto' => false])->assertStatus(422);
        $this->putJson('/api/settings', ['outsideRadiusRule' => 'Allow without reason'])->assertStatus(422);
        $this->putJson('/api/settings', ['earlyClockOutRule' => 'Strictly block'])->assertStatus(422);

        // Nilai yang diubah langsung di DB pun tetap diabaikan
        \DB::table('app_settings')->updateOrInsert(['key' => 'requireSelfiePhoto'], ['value' => 'false']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertTrue($this->getJson('/api/settings')->json('data.requireSelfiePhoto'));
    }

    public function test_hr_can_set_work_hours_only_and_duration_follows(): void
    {
        $admin = $this->makeUser('adm@example.test', 'Admin', 'Admin');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');

        $this->actingAsUser($staff)->putJson('/api/settings/work-hours', ['workStartTime' => '08:00', 'workEndTime' => '17:00'])->assertStatus(403);
        $this->actingAsUser($hr)->putJson('/api/settings/work-hours', ['workStartTime' => '18:00', 'workEndTime' => '17:00'])
            ->assertStatus(422)->assertSee('Jam pulang harus setelah jam masuk', false);
        $this->putJson('/api/settings/work-hours', ['workStartTime' => '8:00'])->assertStatus(422);
        $this->putJson('/api/settings/work-hours', ['workStartTime' => '8:00', 'workEndTime' => '16:30', 'workRadius' => 999])->assertOk();

        $data = $this->getJson('/api/settings')->json('data');
        $this->assertSame('08:00', $data['workStartTime']);
        $this->assertSame('16:30', $data['workEndTime']);
        $this->assertEquals(8.5, $data['workingDuration']);
        $this->assertSame(50, $data['workRadius'], 'HR hanya bisa mengubah jam kerja');
        $this->assertSame('08:00:59', config('hris.attendance.late_after'));

        // Durasi kerja tidak bisa disetel terpisah; jam pulang sebelum jam masuk juga ditolak di Pengaturan Admin
        $this->actingAsUser($admin)->putJson('/api/settings', ['workingDuration' => 4])->assertOk();
        $this->assertEquals(8.5, $this->getJson('/api/settings')->json('data.workingDuration'));
        $this->putJson('/api/settings', ['workEndTime' => '07:00'])->assertStatus(422);
    }
}
