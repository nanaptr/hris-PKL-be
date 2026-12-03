<?php

namespace Tests\Feature\Hris;

use App\Support\AppSettings;

/** Teks yang dikirim ke karyawan memakai data dari database (Pengaturan, akun HR), bukan nilai tertulis di kode. */
class NoHardcodeTest extends HrisTestCase
{
    public function test_emergency_leave_template_uses_company_setting_and_hr_accounts(): void
    {
        config(['hris.leave.emergency_email' => null]);
        $this->makeUser('hr.satu@example.test', 'HR', 'HR', 'HR Satu');
        $this->makeUser('hr.dua@example.test', 'HR', 'HR', 'HR Dua');
        $staff = $this->makeUser('staf@example.test', 'Staff', 'Sales', 'Staf Uji');
        AppSettings::update(['companyName' => 'PT Contoh Uji']);

        $body = $this->actingAsUser($staff)->get('/api/cuti/template-email')->assertOk()->streamedContent();

        $this->assertStringContainsString('PT Contoh Uji', $body);
        $this->assertStringContainsString('hr.satu@example.test', $body);
        $this->assertStringContainsString('hr.dua@example.test', $body);
        $this->assertStringContainsString('Staf Uji', $body);
        $this->assertStringNotContainsString('Sinergi', $body);
        $this->assertStringNotContainsString('hr@lenna.ai', $body);
    }

    public function test_leave_rows_follow_the_employee_balance(): void
    {
        $staff = $this->makeUser('staf2@example.test', 'Staff', 'Sales', 'Staf Dua');
        $id = \DB::table('cuti')->insertGetId([
            'id_karyawan' => $staff->employee->id, 'tanggal_mulai_cuti' => '2026-12-01', 'tanggal_selesai_cuti' => '2026-12-01',
            'keterangan' => '-', 'status' => 'pending', 'sisa_hari' => 99, 'judul' => 'Cuti Tahunan', 'type' => 'tahunan', 'days' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $remaining = \App\Support\LeaveBalance::syncColumn($staff->employee->fresh());

        $this->assertSame($remaining, (int) \DB::table('cuti')->where('id', $id)->value('sisa_hari'));
        $this->assertSame($remaining, (int) $staff->employee->fresh()->sisa_cuti);
    }

    public function test_new_employee_balance_column_matches_prorated_quota(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-25 10:00', 'Asia/Jakarta'));
        $e = app(\App\Services\EmployeeService::class)->createEmployee([
            'name' => 'Baru', 'email' => 'baru@example.test', 'password' => 'secret-pass',
            'position_id' => $this->positions['Staff'], 'division_id' => $this->divisions['Sales'], 'join_date' => '2026-11-25',
        ]);

        $this->assertSame(\App\Support\LeaveBalance::compute($e->fresh())['remaining'], (int) \DB::table('employees')->where('id', $e->id)->value('sisa_cuti'));
    }

    public function test_owner_name_and_employee_number_come_from_db_on_every_record(): void
    {
        $u = $this->makeUser('pemilik@example.test', 'Staff', 'Sales', 'Nama Asli');
        \DB::table('employees')->where('user_id', $u->id)->update(['nik' => 'EMP-042']);
        foreach (['leaves', 'loans', 'attendance', 'overtime'] as $col) {
            $d = \App\Support\RecordNames::stamp($col, 'pemilik@example.test', ['name' => 'Palsu', 'empId' => 'x']);
            $this->assertSame(['Nama Asli', 'EMP-042'], [$d['name'], $d['empId']], $col);
        }
    }
}
