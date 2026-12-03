<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'table_name', 'record_id', 'changes', 'ip_address'];

    protected $casts = ['changes' => 'array'];
}
