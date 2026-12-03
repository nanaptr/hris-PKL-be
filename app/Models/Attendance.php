<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    use HasFactory;

    /** Status attendance yang berasal dari cuti yang sudah disetujui. */
    public const LEAVE_STATUSES = ['cuti', 'izin', 'sakit', 'melahirkan'];

    protected $fillable = [
        'employee_id',
        'date',
        'end_date',
        'check_in_time',
        'check_out_time',
        'check_in_location',
        'check_out_location',
        'check_in_notes',
        'check_out_notes',
        'status',
        'work_type',
        'ip_address',
        'work_duration',
        'check_in_photo',
        'check_in_distance',
        'check_out_distance',
        'check_in_outside_radius',
        'check_out_outside_radius',
        'is_late',
        'is_early_leave',
        'is_overtime',
        'is_late_checkout',
    ];

    protected $casts = [
        'check_in_location' => 'array',
        'check_out_location' => 'array',
        'date' => 'date',
        'check_in_outside_radius' => 'boolean',
        'check_out_outside_radius' => 'boolean',
        'is_late' => 'boolean',
        'is_early_leave' => 'boolean',
        'is_overtime' => 'boolean',
        'is_late_checkout' => 'boolean',
    ];

    // Path foto adalah detail internal; diakses lewat endpoint terotorisasi.
    protected $hidden = ['check_in_photo'];

    protected $appends = ['has_check_in_photo'];

    public function getHasCheckInPhotoAttribute(): bool
    {
        return !empty($this->attributes['check_in_photo'] ?? null);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function cuti()
    {
        return $this->belongsTo(Cuti::class, 'employee_id', 'id_karyawan')
            ->where(function($query) {
                $query->whereDate('tanggal_mulai_cuti', '<=', $this->date)
                    ->whereDate('tanggal_selesai_cuti', '>=', $this->date);
            });
    }
}