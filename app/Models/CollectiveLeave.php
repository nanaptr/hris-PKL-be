<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectiveLeave extends Model
{
    protected $fillable = ['date', 'name', 'deducted_at', 'created_by'];

    protected $casts = ['date' => 'date', 'deducted_at' => 'datetime'];
}
