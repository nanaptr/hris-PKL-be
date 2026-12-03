<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

// Foto selfie absensi disimpan terenkripsi (AES-256 lewat APP_KEY) di kolom data pada tabel records
class PhotoCrypt
{
    private const PREFIX = 'enc:';

    public static function encrypt(array $data): array
    {
        $p = $data['photo'] ?? null;
        if (is_string($p) && $p !== '' && !str_starts_with($p, self::PREFIX)) {
            $data['photo'] = self::PREFIX . Crypt::encryptString($p);
        }

        return $data;
    }

    public static function decrypt(array $data): array
    {
        $p = $data['photo'] ?? null;
        if (is_string($p) && str_starts_with($p, self::PREFIX)) {
            try {
                $data['photo'] = Crypt::decryptString(substr($p, strlen(self::PREFIX)));
            } catch (\Throwable $e) {
                \Log::warning('Foto absensi gagal didekripsi: ' . $e->getMessage());
                $data['photo'] = null;
            }
        }

        return $data;
    }

    /** Enkripsi foto lama yang masih berupa teks biasa. */
    public static function encryptExisting(): int
    {
        $n = 0;
        foreach (\DB::table('records')->where('collection', 'attendance')->get() as $r) {
            $d = json_decode($r->data, true) ?: [];
            $p = $d['photo'] ?? null;
            if (is_string($p) && $p !== '' && !str_starts_with($p, self::PREFIX)) {
                \DB::table('records')->where(['collection' => 'attendance', 'id' => $r->id])
                    ->update(['data' => json_encode(self::encrypt($d))]);
                $n++;
            }
        }

        return $n;
    }
}
