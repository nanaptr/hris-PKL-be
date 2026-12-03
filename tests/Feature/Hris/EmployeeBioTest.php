<?php

namespace Tests\Feature\Hris;

/**
 * Data pribadi & administrasi karyawan (kolom tabel employees: tanggal lahir, alamat, NPWP, BPJS, rekening, dst.).
 */
class EmployeeBioTest extends HrisTestCase
{
    public function test_employee_fills_own_personal_data_through_profile_but_not_administrative_data(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $this->actingAsUser($staff)->putJson('/api/profile', [
            'place_of_birth' => 'Bandung', 'birth_date' => '1998-04-12', 'gender' => 'Perempuan', 'religion' => 'Islam',
            'education' => 'S1', 'address' => 'Jl. Merdeka 1', 'emergency_contact' => 'Ibu - 0812',
            'npwp' => '123', 'bank' => 'BCA', 'account_number' => '999', 'level' => 'L9',
        ])->assertOk()->assertJsonPath('data.birth_date', '1998-04-12')->assertJsonPath('data.place_of_birth', 'Bandung');

        $e = $staff->employee()->first();
        $this->assertSame('Perempuan', $e->gender);
        $this->assertSame('Jl. Merdeka 1', $e->address);
        $this->assertNull($e->npwp);
        $this->assertNull($e->bank);
        $this->assertNull($e->account_number);
        $this->assertNull($e->level);

        // Jalur data karyawan juga tidak bisa dipakai karyawan untuk mengisi data administrasinya sendiri
        $this->actingAsUser($staff)->putJson("/api/employees/{$e->id}", ['npwp' => '123', 'account_number' => '999', 'religion' => 'Kristen'])->assertOk();
        $e->refresh();
        $this->assertNull($e->npwp);
        $this->assertNull($e->account_number);
        $this->assertSame('Kristen', $e->religion);

        // Tanggal lahir di masa depan dan jenis kelamin di luar pilihan ditolak
        $this->actingAsUser($staff)->putJson('/api/profile', ['birth_date' => now()->addDay()->toDateString()])->assertStatus(422);
        $this->actingAsUser($staff)->putJson('/api/profile', ['gender' => 'X'])->assertStatus(422);
        // Mengosongkan isian = null
        $this->actingAsUser($staff)->putJson('/api/profile', ['address' => ''])->assertOk()->assertJsonPath('data.address', null);
    }

    public function test_hr_fills_administrative_data_of_an_employee(): void
    {
        $staff = $this->makeUser('s@example.test', 'Staff', 'Product');
        $hr = $this->makeUser('hr@example.test', 'HR', 'HR');
        $e = $staff->employee()->first();
        $this->actingAsUser($hr)->putJson("/api/employees/{$e->id}", [
            'npwp' => '12.345.678.9-012.345', 'bpjs_tk' => '1111', 'bpjs_kesehatan' => '2222', 'bank' => 'Mandiri',
            'account_number' => '1234567890', 'employee_grade' => 'G3', 'level' => 'Senior', 'birth_date' => '1995-01-31',
        ])->assertOk();
        $e->refresh();
        $this->assertSame('Mandiri', $e->bank);
        $this->assertSame('1234567890', $e->account_number);
        $this->assertSame('G3', $e->employee_grade);

        // Profil pemilik menampilkan data administrasi yang diisi HR (hanya dibaca)
        $this->actingAsUser($staff)->getJson('/api/profile')->assertOk()
            ->assertJsonPath('data.bank', 'Mandiri')->assertJsonPath('data.birth_date', '1995-01-31');
    }
}
