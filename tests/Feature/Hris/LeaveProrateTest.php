<?php

namespace Tests\Feature\Hris;

use App\Support\AppSettings;
use App\Support\LeaveBalance;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// Cuti prorata bertahap: di tahun masuk, bulan bergabung tidak dapat cuti
class LeaveProrateTest extends HrisTestCase
{
    private function balance(string $join, string $asOf, array $meta = []): array
    {
        static $n = 0;
        $u = $this->makeUser('p' . (++$n) . '@example.test', 'Staff', 'Product');
        DB::table('employees')->where('id', $u->employee_id)->update(['join_date' => $join]);
        if ($meta) {
            DB::table('records')->insert(['collection' => 'employeeMeta', 'id' => $u->email, 'owner_email' => $u->email,
                'data' => json_encode(['id' => $u->email, 'email' => $u->email, 'leaveConfig' => $meta]), 'created_at' => now(), 'updated_at' => now()]);
        }

        return LeaveBalance::compute($u->employee()->first(), Carbon::parse($asOf));
    }

    protected function setUp(): void
    {
        parent::setUp();
        AppSettings::update(['defaultLeaveQuota' => 14, 'prorateByJoinDate' => true, 'prorateDaysPerMonth' => 1, 'prorateEndMonth' => 11, 'deductCollectiveLeave' => false]);
    }

    public function test_join_year_is_prorated_and_next_year_is_full(): void
    {
        $this->assertSame([5, true], [($b = $this->balance('2026-06-01', '2026-11-19'))['quota'], $b['prorated']]);   // Jul..Nov
        $this->assertSame(10, $this->balance('2026-01-15', '2026-11-19')['quota']);                                      // Feb..Nov
        $this->assertSame(0, $this->balance('2026-11-18', '2026-11-19')['quota']);                                       // bulan masuk tidak dihitung
        $this->assertSame([14, false], [($b = $this->balance('2026-06-01', '2027-01-01'))['quota'], $b['prorated']]);  // tahun berikutnya penuh
        $this->assertSame(14, $this->balance('2023-03-01', '2026-11-19')['quota']);
    }

    public function test_quota_grows_one_day_each_month_after_the_join_month(): void
    {
        $expect = ['2026-06-20' => 0, '2026-07-01' => 1, '2026-08-15' => 2, '2026-09-30' => 3, '2026-10-01' => 4, '2026-11-01' => 5, '2026-12-31' => 5, '2027-01-01' => 14];
        foreach ($expect as $asOf => $q) {
            $this->assertSame($q, $this->balance('2026-06-01', $asOf)['quota'], "per {$asOf}");
        }
    }

    public function test_settings_and_hr_overrides(): void
    {
        AppSettings::update(['prorateDaysPerMonth' => 2]);
        $this->assertSame(10, $this->balance('2026-06-01', '2026-11-19')['quota']);
        $this->assertSame(14, $this->balance('2026-01-15', '2026-11-19')['quota']);                                     // tidak melebihi kuota dasar
        // Kuota khusus HR dipakai apa adanya (tanpa prorata); penyesuaian HR ditambahkan
        $this->assertSame([6, false], [($b = $this->balance('2026-06-01', '2026-11-19', ['quota' => 6]))['quota'], $b['prorated']]);
        $this->assertSame(13, $this->balance('2026-06-01', '2026-11-19', ['adjustments' => [['days' => 3, 'year' => 2026]]])['quota']);
        AppSettings::update(['prorateByJoinDate' => false]);
        $this->assertSame(14, $this->balance('2026-06-01', '2026-11-19')['quota']);
    }

    public function test_collective_leave_before_joining_is_not_deducted(): void
    {
        AppSettings::update(['deductCollectiveLeave' => true]);
        foreach (['2026-03-20', '2026-12-24'] as $d) {
            DB::table('holidays')->insert(['date' => $d, 'name' => 'Cuti bersama', 'type' => 'cuti-bersama', 'created_at' => now(), 'updated_at' => now()]);
        }
        // Masuk Juni: cuti bersama Maret (sebelum masuk) tidak memotong; 24 Des baru memotong setelah lewat
        $b = $this->balance('2026-06-01', '2026-11-19');
        $this->assertSame([5, 0, 5], [$b['quota'], $b['collective'], $b['remaining']]);
        $b = $this->balance('2026-06-01', '2026-12-28');
        $this->assertSame([5, 1, 4], [$b['quota'], $b['collective'], $b['remaining']]);
    }
}
