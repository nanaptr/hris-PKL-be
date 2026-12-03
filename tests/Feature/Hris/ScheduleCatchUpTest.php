<?php

namespace Tests\Feature\Hris;

use App\Support\ScheduledJobs;
use Carbon\Carbon;

/**
 * Tugas terjadwal yang terlewat (komputer tidur/mati) disusulkan begitu menyala lagi, tanpa dobel.
 */
class ScheduleCatchUpTest extends HrisTestCase
{
    private const DAILY = '59 23 * * *';

    public function test_missed_daily_job_is_caught_up_after_waking(): void
    {
        // Terakhir jalan 23 Nov 23:59 WIB; komputer tidur melewati 24 Nov 23:59; menyala 25 Nov 09:10 WIB
        $last = Carbon::parse('2026-11-23 23:59:30', 'Asia/Jakarta');
        $wake = Carbon::parse('2026-11-25 09:10:00', 'Asia/Jakarta');
        $this->assertTrue(ScheduledJobs::needsCatchUp('loan-payroll', self::DAILY, $last, $wake));
    }

    public function test_job_that_already_ran_is_not_repeated(): void
    {
        $last = Carbon::parse('2026-11-24 23:59:40', 'Asia/Jakarta');
        $now = Carbon::parse('2026-11-25 09:10:00', 'Asia/Jakarta');
        $this->assertFalse(ScheduledJobs::needsCatchUp('loan-payroll', self::DAILY, $last, $now));
    }

    public function test_catch_up_waits_for_the_regular_run_to_finish(): void
    {
        // 00:05: jadwal 23:59 mungkin masih berjalan, tunggu masa tenggang dulu
        $last = Carbon::parse('2026-11-23 23:59:30', 'Asia/Jakarta');
        $now = Carbon::parse('2026-11-25 00:05:00', 'Asia/Jakarta');
        $this->assertFalse(ScheduledJobs::needsCatchUp('loan-payroll', self::DAILY, $last, $now));
        $this->assertTrue(ScheduledJobs::needsCatchUp('loan-payroll', self::DAILY, $last, $now->copy()->addMinutes(10)));
    }

    public function test_december_reminder_is_not_sent_without_a_record_of_the_last_run(): void
    {
        $now = Carbon::parse('2026-12-02 08:00:00', 'Asia/Jakarta');
        $this->assertFalse(ScheduledJobs::needsCatchUp('december-reminder', '59 23 1,15,25 12 *', null, $now));
        // Tapi pengingat yang benar-benar terlewat (ada catatan sebelumnya) disusulkan sekali
        $this->assertTrue(ScheduledJobs::needsCatchUp('december-reminder', '59 23 1,15,25 12 *', Carbon::parse('2025-12-25 23:59:30', 'Asia/Jakarta'), $now));
    }

    public function test_yearly_leave_reset_missed_on_new_year_is_caught_up(): void
    {
        $last = Carbon::parse('2026-01-01 23:59:30', 'Asia/Jakarta');
        $now = Carbon::parse('2027-01-03 08:00:00', 'Asia/Jakarta');
        $this->assertTrue(ScheduledJobs::needsCatchUp('reset-cuti', '59 23 1 1 *', $last, $now));
    }
}
