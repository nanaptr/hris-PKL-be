<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
   use HasFactory, \App\Models\Concerns\LogsActivity;

   protected $table = 'employees';

   protected static function booted(): void
   {
      // Nama karyawan diganti (profil sendiri / HR): nama di catatan absensi, cuti, pinjaman ikut diperbarui
      static::updated(function (Employee $e) {
         if ($e->wasChanged('name')) {
            $email = $e->user_id ? \App\Models\User::whereKey($e->user_id)->value('email') : null;
            \App\Support\RecordNames::rename($email, (string) $e->getRawOriginal('name'), (string) $e->name);
         }
      });
   }

   protected $fillable = [
      'name',
      'nik',
      'birth_date',
      'education',
      'address',
      'place_of_birth',
      'join_date',
      'division_id',
      'position_id',
      'user_id',
      'photo',
      'photo_url',
      'sisa_cuti',
      'employee_grade',
      'level',
      'gender',
      'religion',
      'emergency_contact',
      'npwp',
      'bpjs_tk',
      'bpjs_kesehatan',
      'bank',
      'account_number',
      'phone_number'
   ];

   /**   
    * Relasi ke tabel divisions
    */
   public function division(): BelongsTo
   {
      return $this->belongsTo(Division::class);
   }

   /**
    * Relasi ke tabel positions
    */
   public function position(): BelongsTo
   {
      return $this->belongsTo(Position::class);
   }

   /**
    * Relasi ke tabel users
    */
   public function user(): BelongsTo
   {
      return $this->belongsTo(User::class);
   }

   public function lemburan()
   {
      return $this->hasMany(Lemburan::class);
   }

   // Relasi ke manajemen asset sebagai karyawan utama (id_karyawan)
   public function manajemenAssets()
   {
      return $this->hasMany(Asset::class, 'id_karyawan');
   }

   // Relasi ke manajemen asset sebagai penerima (id_karyawan_penerima)
   public function assetsDiterima()
   {
      return $this->hasMany(Asset::class, 'id_karyawan_penerima');
   }

   public function Cuti()
   {
      return $this->hasMany(Cuti::class);
   }

   public function lemburanMaster()
   {
      return $this->hasOne(LemburanMaster::class);
   }

   public function contracts()
   {
      return $this->hasMany(Contract::class, 'employee_id');
   }
}
