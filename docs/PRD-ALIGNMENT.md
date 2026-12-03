# Penyesuaian Backend dengan PRD HRIS v1.0.0

Dokumen ini memetakan requirement PRD ke implementasi, mencatat perubahan API yang
memengaruhi frontend, dan daftar hal yang **belum** dikerjakan.

## Setup yang wajib

1. `php artisan migrate` (ada 5 migrasi baru, `2026_11_09_*`).
2. Isi `.env` (lihat `.env.example`, bagian HRIS): **`OFFICE_LATITUDE` / `OFFICE_LONGITUDE`** wajib.
   Jika kosong, semua Clock In/Out dianggap di luar radius dan wajib keterangan.
3. Konfigurasi email (`MAIL_*`) agar email approval/penolakan cuti dan kontrak pinjaman terkirim.
   Kegagalan kirim email dicatat di log dan tidak menggagalkan proses approval.
4. Scheduler harus berjalan (`php artisan schedule:run` tiap menit) untuk reset cuti 1 Jan dan reminder Desember.
5. Test: `php artisan test` (SQLite in-memory; `phpunit.xml` sekarang memakai SQLite agar test tidak menyentuh DB asli).

## Role

Role diturunkan dari nama posisi (`User::role()`, `config/hris.php` → `roles`):

| Role | Posisi |
|---|---|
| `hr` | HR |
| `finance` | Finance |
| `c_level` | CEO, CMO, CCO, CTO, CFO, COO |
| `karyawan` | Staff |
| `atasan` | posisi lain (Product Manager, Project Manager, Head …) |

Cakupan data ditentukan satu tempat: `App\Support\AccessScope` (HR = semua, Atasan/C-level = divisi
sendiri, Karyawan/Finance = diri sendiri). Route dibatasi dengan middleware `role:hr,atasan,...`.

## Pemetaan requirement

| PRD | Implementasi |
|---|---|
| ABS-01 | `POST /api/attendance/check-in` wajib file `photo` (multipart), disimpan di disk private, dilihat lewat `GET /api/attendance/{id}/photo` (terotorisasi). **Keterbatasan:** server tidak bisa membuktikan foto dari kamera vs galeri; larangan galeri harus ditegakkan di klien (`getUserMedia`/`capture`). |
| ABS-02/03/14/15 | Haversine ke titik kantor, radius 50 m (`OFFICE_RADIUS_METERS`). Di luar radius → `notes` wajib (422). Jarak & penanda disimpan. |
| ABS-04/05/16 | Clock Out < 9 jam **diizinkan** tetapi `notes` wajib (sebelumnya ditolak total). |
| ABS-06 | Clock Out untuk hari yang terlewat wajib `notes`. |
| ABS-07 | Response check-out berisi `overtime_reminder` (ke OMS) jika lewat `ATTENDANCE_OVERTIME_AFTER` (default 18:00, **asumsi**, mohon konfirmasi). |
| ABS-08..10 | Riwayat sendiri; `GET /api/attendance/recap?month=YYYY-MM` (Atasan = divisi, HR = semua). |
| ABS-11 | `GET /api/attendance/export` → CSV (Atasan/HR saja; sel dinetralkan dari formula injection). |
| ABS-12/13 | Notifikasi personal bila > 3x terlambat / Clock Out dini per bulan; juga ada di field `warnings` response. |
| CUT-01..03 | `judul`, `keterangan`, rentang tanggal; maks 3 hari kerja; minimal 5 hari kerja sebelumnya (hanya cuti tahunan). Saldo yang masih pending ikut dicadangkan. |
| CUT-04 | `GET /api/cuti/template-email` (template terisi data pemohon). |
| CUT-05 | Approval berjenjang: Atasan (`approval_stage=head`) → HR (`hr`). Tahap & hak approver dihitung server. Pengajuan HR disetujui C-level. Tidak boleh approve pengajuan sendiri. Antrian: `GET /api/admin/cuti/queue`. |
| CUT-06/07 | Email otomatis (`LeaveDecisionMail`); penolakan wajib alasan. |
| CUT-08..12 | Kuota 12 (`LEAVE_ANNUAL_QUOTA`), potong saat approval final (idempotent via `days_deducted`), kembali bila dibatalkan HR, reset 1 Jan, reminder Desember (`cuti:december-reminder` + field `warning` di `/cuti/my-cuti`). |
| CUT-09 | `POST /api/admin/collective-leaves` (HR) memotong 1 hari dari semua karyawan. |
| CUT-13..15 | Jenis `tahunan`/`sakit`/`melahirkan`. Sakit: tanpa batas hari, **wajib** lampiran dokter (`attachment`), tidak memotong saldo. Melahirkan: batas atas `LEAVE_MATERNITY_MAX_DAYS` (default 180; **perlu konfirmasi HR**), tidak memotong saldo. |
| CUT-16..18 | `GET /api/reports/cuti` dan `/export` (CSV), ter-scope per role. |
| PIN-01 | `title`, `reason`, `amount`, `tenor ∈ {1,3,6,12}`. Identitas/status/approval diisi server. |
| PIN-02 | Tidak ada validasi/penyimpanan gaji; dicek manual HR/Finance. |
| PIN-03/04/05 | `PUT /api/loans/{id}/review`: HR, Finance, lalu C-level menandatangani. Setelah ketiganya: status `approved`, email berisi kontrak PDF + tanggal pencairan. Penolakan wajib alasan + email. |
| PIN-06/07 | `GET /api/loans/employee` (milik sendiri); `GET /api/loans` hanya HR/Finance (C-level: yang menunggu tanda tangan). |
| PIN-08 | Jadwal cicilan dibuat saat approval final; Finance mencatat via `PUT /api/loans/{id}/installments/{n}`; sisa pinjaman & `settled_at` dihitung ulang. |
| PIN-09 | `GET /api/loans/benefit-info`. |
| GEN-02 | `GET /api/dashboard` (isi berbeda per role). |
| GEN-03 | Notifikasi in-app + email untuk perubahan status. |
| GEN-04 | Tabel `approval_logs` (pelaku, role, status lama/baru, catatan, IP). |
| GEN-06 | Tabel `activity_logs`: create/update/delete model `Employee` & `Loan` (nilai kolom sensitif disamarkan), plus read pada detail pinjaman/karyawan dan export. |
| GEN-07 | Otorisasi di backend untuk absensi, cuti, pinjaman, karyawan, notifikasi. `employee_id`/`id_karyawan`/`userId` dari klien tidak dipercaya. |
| 6.1 | `DemoSeeder` (data sintetis, tidak jalan di production); password seeder admin tidak lagi hardcoded. |

## Perubahan yang memengaruhi frontend

- `POST /attendance/check-in` sekarang **multipart** dengan `photo`, `latitude`, `longitude` (atau `location` JSON lama). `employee_id` boleh dikirim tapi harus milik sendiri. `check-out` memakai `latitude`/`longitude`.
- Jenis cuti: `cuti` → `tahunan` (nilai `cuti` lama masih diterima dan dipetakan); `izin` dihapus dari form. `POST /cuti` wajib `judul`; `dateRanges` (banyak rentang sekaligus) dihapus; `status`/`id_karyawan` diabaikan.
- Cuti tidak lagi membuat record attendance saat diajukan, hanya saat disetujui final.
- Pinjaman: `employee_name`, `join_date`, `position`, `status`, `*_approval` dari klien diabaikan. `PUT /loans/{id}` hanya untuk mengisi nominal disetujui/tanggal pencairan (HR/Finance); keputusan lewat `/review`.
- Error 403 untuk akses ke data orang lain; endpoint admin sekarang memakai `role:` bukan `isNotStaff` (Finance tidak lagi melihat absensi/cuti).
- `POST /register` dinonaktifkan.

## Belum dikerjakan / perlu keputusan

- **Enkripsi data sensitif at-rest** (PRD Section 6): NIK/NPWP/BPJS/rekening masih plaintext. Membutuhkan migrasi data (kolom `nik` unique dan panjang 16) sehingga tidak diubah diam-diam.
- **Modul di luar PRD** (Lembur, Asset, Contract) tidak diubah dan masih memakai pengecekan lama (`isNotStaff`, tanpa object-level authorization). Perlu diputuskan: dipertahankan (dan diamankan) atau dikeluarkan dari aplikasi ini.
- **SSO** (GEN-01): hanya email-password yang ada.
- Log akses *baca* DB hanya dicatat di titik aplikasi (detail pinjaman/karyawan, export), bukan setiap query; log level DB/DBA berada di luar aplikasi.
- Eskalasi warning ke atasan/HR, integrasi payroll: Fase 2/3 sesuai PRD.
- Migrasi cuti diuji pada SQLite; jalur MySQL (`ALTER TABLE ... MODIFY`) belum dijalankan terhadap MySQL asli.
