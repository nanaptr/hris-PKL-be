<?php

namespace Tests\Feature\Hris;

use App\Models\Division;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class HrisTestCase extends TestCase
{
    use RefreshDatabase;

    protected array $positions = [];
    protected array $divisions = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hris.office.latitude' => -6.2000,
            'hris.office.longitude' => 106.8166,
            'hris.office.radius_meters' => 50,
        ]);

        foreach (['Staff', 'Product Manager', 'HR', 'Finance', 'CEO'] as $name) {
            $this->positions[$name] = Position::create(['name' => $name])->id;
        }
        foreach (['Product', 'Sales', 'HR', 'Finance', 'Admin'] as $name) {
            $this->divisions[$name] = Division::create(['name' => $name])->id;
        }
    }

    protected function makeUser(string $email, string $position, string $division, ?string $name = null): User
    {
        $user = User::create(['email' => $email, 'password' => bcrypt('secret-pass')]);
        $employee = Employee::create([
            'name' => $name ?? $email,
            'join_date' => '2024-01-01',
            'position_id' => $this->positions[$position],
            'division_id' => $this->divisions[$division],
            'user_id' => $user->id,
            'sisa_cuti' => 12,
        ]);
        $user->update(['employee_id' => $employee->id]);

        return $user->fresh();
    }

    /** Foto selfie tiruan dari kamera: JPEG 320x240 berisi derau acak (berbeda untuk tiap $seed). */
    protected function selfie(int $seed = 1, int $w = 320, int $h = 240, bool $plain = false): string
    {
        mt_srand($seed);
        $img = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x += 4) {
            for ($y = 0; $y < $h; $y += 4) {
                $v = $plain ? 90 : mt_rand(0, 255);
                imagefilledrectangle($img, $x, $y, $x + 3, $y + 3, imagecolorallocate($img, $v, $plain ? 90 : mt_rand(0, 255), $v));
            }
        }
        ob_start();
        imagejpeg($img, null, 70);

        return 'data:image/jpeg;base64,' . base64_encode(ob_get_clean());
    }

    protected function actingAsUser(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }
}
