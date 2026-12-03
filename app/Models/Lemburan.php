<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lemburan extends Model
{
    use HasFactory;

    protected $table = 'lemburan';

    protected $fillable = [
        'tgl_lembur',
        'employee_id',
        'waktu_mulai',
        'waktu_selesai',
        'total_duration',
        'keterangan_pengerjaan',
        'ttd_karyawan',
        'ttd_atasan',
        'status',
        'alasan_penolakan',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function lemburanMaster()
    {
        return $this->hasOne(LemburanMaster::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'reference_id');
    }
}
