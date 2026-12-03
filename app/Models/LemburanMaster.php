<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LemburanMaster extends Model
{
    use HasFactory;

    protected $table = 'lemburan_master';

    protected $fillable = [
        'employee_id',
        'lemburan_id',
        'total_lemburan',
    ];

    protected $casts = [
        'lemburan_id' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function lemburan()
    {
        return $this->belongsTo(Lemburan::class);
    }
}