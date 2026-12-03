<?php

namespace App\Services;

use App\Models\ApprovalLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** GEN-04: audit trail untuk seluruh aktivitas approval (timestamp + pelaku). */
class AuditLogger
{
    public static function approval(Model $subject, string $action, ?User $actor, ?string $from, ?string $to, ?string $notes = null): void
    {
        try {
            ApprovalLog::create([
                'subject_type' => class_basename($subject),
                'subject_id' => $subject->getKey(),
                'action' => $action,
                'from_status' => $from,
                'to_status' => $to,
                'actor_user_id' => $actor?->id,
                'actor_role' => $actor?->role(),
                'notes' => $notes,
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            // Audit tidak boleh menggagalkan proses bisnis, tapi kegagalannya harus terlihat.
            Log::error('AuditLogger failed: ' . $e->getMessage());
        }
    }
}
