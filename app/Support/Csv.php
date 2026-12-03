<?php

namespace App\Support;

class Csv
{
    /** Cegah CSV/formula injection: sel yang diawali = + - @ tab/CR di-prefix tanda petik. */
    public static function cell($value): string
    {
        if ($value === null) {
            return '';
        }
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /** @param iterable<array> $rows */
    public static function download(string $filename, array $header, iterable $rows)
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
