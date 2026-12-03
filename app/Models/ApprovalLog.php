<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'subject_type', 'subject_id', 'subject_ref', 'action', 'from_status', 'to_status',
        'actor_user_id', 'actor_role', 'notes', 'ip_address',
    ];
}
