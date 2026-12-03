<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CutiMaster extends Model
{
    use HasFactory;

    protected $table = 'cuti_master';

    protected $fillable = [
        'employee_id',
        'cuti_id',
        'total_cuti',
        'pending_count',
        'approved_count',
        'rejected_count'
    ];

    protected $casts = [
        'cuti_id' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function cuti()
    {
        return $this->hasMany(Cuti::class, 'id_karyawan', 'employee_id');
    }
}