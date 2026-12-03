<?php

namespace Tests\Feature\Hris;

use App\Services\EmployeeService;
use App\Support\EmployeeNik;
use Illuminate\Support\Facades\DB;

/** Nomor karyawan EMP-xxx dibuat server (form HR maupun Admin) dan tidak bisa diubah lewat edit. */
class EmployeeNikTest extends HrisTestCase
{
    private function create(string $email, ?string $nik = null)
    {
        return app(EmployeeService::class)->createEmployee(array_filter([
            'name' => $email, 'email' => $email, 'password' => 'secret-pass', 'nik' => $nik,
            'position_id' => $this->positions['Staff'], 'division_id' => $this->divisions['Sales'], 'join_date' => '2026-01-01',
        ]));
    }

    public function test_new_employees_get_the_next_emp_number(): void
    {
        $this->assertSame('EMP-001', EmployeeNik::next());
        $this->assertSame('EMP-001', $this->create('a@example.test')->nik);
        // Nomor kiriman form diabaikan; format lama (angka) tidak memengaruhi urutan
        DB::table('employees')->insert(['name' => 'Lama', 'nik' => '1001001009', 'join_date' => '2020-01-01',
            'position_id' => $this->positions['Staff'], 'division_id' => $this->divisions['Sales'], 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('EMP-002', $this->create('b@example.test', '1001001234')->nik);
        // Nomor terbesar + 1, bukan jumlah karyawan
        DB::table('employees')->where('nik', 'EMP-002')->update(['nik' => 'EMP-010']);
        $this->assertSame('EMP-011', $this->create('c@example.test')->nik);
        $this->assertSame(14, EmployeeNik::number('emp-014'));
        $this->assertNull(EmployeeNik::number('1001001001'));
    }

    public function test_nik_cannot_be_changed_through_edit(): void
    {
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $e = $this->create('d@example.test');

        $this->actingAsUser($hr)->putJson("/api/employees/{$e->id}", ['nik' => '1234567890', 'name' => 'Nama Baru'])->assertOk();

        $this->assertSame('EMP-001', DB::table('employees')->where('id', $e->id)->value('nik'));
        $this->assertSame('Nama Baru', DB::table('employees')->where('id', $e->id)->value('name'));
    }
}
