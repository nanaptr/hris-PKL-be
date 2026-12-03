<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** GEN-06: log aktivitas database (siapa mengakses/mengubah data apa, kapan) untuk tabel sensitif. */
class ActivityLogger
{
    /** Kolom yang nilainya tidak boleh masuk log (hanya dicatat bahwa kolom itu berubah). */
    public const MASKED = [
        'password', 'nik', 'npwp', 'bpjs_tk', 'bpjs_kesehatan', 'account_number',
        'bank', 'phone_number', 'emergency_contact', 'address', 'birth_date',
    ];

    public static function log(string $action, string $table, $recordId, array $changes = []): void
    {
        try {
            ActivityLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'table_name' => $table,
                'record_id' => $recordId,
                'changes' => $changes ?: null,
                'ip_address' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::error('ActivityLogger failed: ' . $e->getMessage());
        }
    }

    public static function read(Model $model): void
    {
        self::log('read', $model->getTable(), $model->getKey());
    }

    public static function readMany(string $table, array $ids = []): void
    {
        self::log('read', $table, null, $ids ? ['ids' => array_slice($ids, 0, 200)] : []);
    }

    public static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::MASKED, true)) {
                $values[$key] = '***';
            }
        }

        return $values;
    }
}
