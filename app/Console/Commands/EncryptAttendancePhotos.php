<?php

namespace App\Console\Commands;

use App\Support\PhotoCrypt;
use Illuminate\Console\Command;

class EncryptAttendancePhotos extends Command
{
    protected $signature = 'attendance:encrypt-photos';

    protected $description = 'Enkripsi foto absensi lama di tabel records yang masih teks biasa';

    public function handle(): int
    {
        $this->info('Foto absensi dienkripsi: ' . PhotoCrypt::encryptExisting());

        return self::SUCCESS;
    }
}
