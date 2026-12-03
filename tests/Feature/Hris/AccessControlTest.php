<?php

namespace Tests\Feature\Hris;

class AccessControlTest extends HrisTestCase
{
    public function test_self_registration_is_disabled(): void
    {
        $this->postJson('/register', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'Password123!'])
            ->assertStatus(404);
    }

    public function test_employee_records_cannot_be_read_or_edited_by_changing_the_id(): void
    {
        $a = $this->makeUser('a@example.test', 'Staff', 'Product');
        $b = $this->makeUser('b@example.test', 'Staff', 'Product');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');

        $this->actingAsUser($a)->getJson('/api/employees/' . $b->employee->id)->assertStatus(403);
        $this->putJson('/api/employees/' . $b->employee->id, ['name' => 'Hacked', 'email' => 'h@example.test'])->assertStatus(403);
        $this->putJson('/api/employees/' . $b->employee->id . '/update-photo', ['remove_photo' => true])->assertStatus(403);
        $this->getJson('/api/employees')->assertStatus(403);
        $this->getJson('/api/employees/' . $a->employee->id)->assertOk();

        $this->actingAsUser($hr)->getJson('/api/employees/' . $b->employee->id)->assertOk();
    }

    public function test_notifications_are_owned_by_their_recipient(): void
    {
        $a = $this->makeUser('a@example.test', 'Staff', 'Product');
        $b = $this->makeUser('b@example.test', 'Staff', 'Product');
        $n = app(\App\Services\NotificationService::class)->create($a->id, 't', 'm', 'x');

        $this->actingAsUser($b)->putJson("/api/notifications/{$n->id}/read")->assertStatus(404);
        $this->deleteJson("/api/notifications/{$n->id}")->assertStatus(404);
        $this->postJson('/api/notifications/bulk-destroy', ['ids' => [$n->id]]);
        $this->assertDatabaseHas('notifications', ['id' => $n->id]);

        $this->actingAsUser($a)->putJson("/api/notifications/{$n->id}/read")->assertOk();
    }

    public function test_dashboard_differs_per_role(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $pm = $this->makeUser('pm@example.test', 'Product Manager', 'Product');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $fin = $this->makeUser('f@example.test', 'Finance', 'Finance');

        $r = fn ($u) => $this->actingAsUser($u)->getJson('/api/dashboard')->assertOk()->json('data');

        $this->assertSame('karyawan', $r($staff)['role']);
        $this->assertArrayNotHasKey('team', $r($staff));
        $this->assertArrayHasKey('team', $r($pm));
        $this->assertSame('company', $r($hr)['team']['scope']);
        $this->assertArrayHasKey('loans_awaiting_finance', $r($fin)['approvals']);
        $this->assertArrayNotHasKey('team', $r($fin));
    }
}
