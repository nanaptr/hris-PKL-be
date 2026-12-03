<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens;
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'email',
        'password',
        'employee_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    // Role aplikasi berdasarkan nama posisi: karyawan | atasan | hr | finance | c_level
    public function role(): string
    {
        $employee = $this->relationLoaded('employee') ? $this->employee : $this->employee()->with('position')->first();
        $position = strtolower(trim($employee?->position?->name ?? ''));

        foreach (config('hris.roles') as $role => $positions) {
            if (in_array($position, $positions, true)) {
                return $role;
            }
        }

        return $position === '' ? 'karyawan' : 'atasan';
    }

    public function isHr(): bool { return $this->role() === 'hr'; }
    public function isFinance(): bool { return $this->role() === 'finance'; }
    public function isCLevel(): bool { return $this->role() === 'c_level'; }
    public function isAtasan(): bool { return $this->role() === 'atasan'; }
}
