<?php

namespace Database\Defaults\Seeders;

use Illuminate\Support\Facades\DB;

/**
 * Setelah insert dengan id eksplisit, sequence PostgreSQL tidak ikut maju.
 * Tanpa reset, insert berikutnya dari aplikasi akan bentrok di primary key.
 */
trait ResetsSequences
{
    protected function resetSequence(string $table, string $column = 'id'): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "SELECT setval(pg_get_serial_sequence(?, ?), COALESCE((SELECT MAX({$column}) FROM {$table}), 0) + 1, false)",
            [$table, $column]
        );
    }
}
