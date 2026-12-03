<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'message',
        'type',
        'read',
        'details',
        'reference_id',
        'reference_type'
    ];

    protected $casts = [
        'read' => 'boolean',
        'details' => 'array',
    ];

    

    /**
     * Get the user that owns the notification.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the reference model that the notification refers to.
     */
    public function lemburan()
    {
        return $this->belongsTo(Lemburan::class, 'reference_id', 'id');
    }

    public function reference()
    {
        return $this->morphTo();
    }
}