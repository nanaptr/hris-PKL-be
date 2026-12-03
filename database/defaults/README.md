# Default schema & data

Snapshot skema database terbaru (diambil dari `oms_db` pada 2026-12-03) dalam bentuk migration bersih,
plus seeder data default untuk instalasi baru.

Folder ini **terpisah** dari `database/migrations`, jadi `php artisan migrate` biasa tidak menjalankannya.

## Isi

- `migrations/`: 27 tabel, satu file per tabel, urut sesuai dependensi foreign key.
  Kolom, tipe, default, unique, index dan FK sama dengan database saat ini.
- `seeders/`: hanya data master/referensi (tanpa data transaksi):

  | Seeder | Data |
  |---|---|
  | `DivisionSeeder` | 8 divisi |
  | `PositionSeeder` | 8 posisi (id dipertahankan: 1-5, 8, 9, 11) |
  | `AppSettingSeeder` | 29 pengaturan aplikasi (jam kerja, cuti, pinjaman, payroll, RBAC) |
  | `HolidaySeeder` | 77 libur nasional + cuti bersama 2025-2027 (dari `database/data/holidays.json`), 22 cuti bersama, 1 pengecualian libur |
  | `AdminUserSeeder` | Akun `system.admin@lenna.ai` (Admin) dan `admin@lenna.ai` (HR) |

Semua seeder hanya menambah baris yang belum ada (tidak menimpa perubahan Admin/HR) dan aman dijalankan ulang.

## Cara menjalankan (database kosong)

```bash
php artisan migrate --path=database/defaults/migrations
php artisan db:seed --class="Database\Defaults\Seeders\DefaultSeeder"
```

Password admin: isi `SEED_ADMIN_PASSWORD` di `.env`. Kalau kosong, password acak dibuat per akun
dan ditampilkan **sekali** di console.

> Jangan jalankan migration ini di database yang sudah dimigrasi dengan `database/migrations`
> (tabelnya sudah ada, jadi akan gagal "relation already exists"). Pakai satu set saja per database.
