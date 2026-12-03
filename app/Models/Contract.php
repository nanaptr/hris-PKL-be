<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contract extends Model
{
    protected $fillable = [
        'employee_id',
        'contract_type',
        'start_date',
        'end_date',
        'description',
        'is_hidden',
        'last_downloaded_at'
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
        'last_downloaded_at' => 'datetime',
    ];

    protected $attributes = [
        'is_hidden' => false, 
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}