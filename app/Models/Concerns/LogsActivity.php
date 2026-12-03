<?php

namespace App\Models\Concerns;

use App\Services\ActivityLogger;

/** Pasang di model tabel sensitif (employees, loans, ...) agar create/update/delete tercatat (GEN-06). */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function ($model) {
            ActivityLogger::log('create', $model->getTable(), $model->getKey());
        });

        static::updated(function ($model) {
            $changes = [];
            foreach ($model->getChanges() as $key => $new) {
                if ($key === 'updated_at') {
                    continue;
                }
                $changes[$key] = ['old' => $model->getOriginal($key), 'new' => $new];
            }
            if ($changes) {
                $flat = [];
                foreach ($changes as $key => $pair) {
                    $flat[$key] = in_array($key, ActivityLogger::MASKED, true)
                        ? ['old' => '***', 'new' => '***']
                        : $pair;
                }
                ActivityLogger::log('update', $model->getTable(), $model->getKey(), $flat);
            }
        });

        static::deleted(function ($model) {
            ActivityLogger::log('delete', $model->getTable(), $model->getKey());
        });
    }
}
