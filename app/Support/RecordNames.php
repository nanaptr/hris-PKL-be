<?php

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;

/**
 * Nama di catatan (records: absensi, cuti, pinjaman, lembur) selalu mengikuti tabel employees.
 *  - ownerName(): saat catatan disimpan, kolom `name` diisi nama pemilik dari DB (bukan teks kiriman browser);
 *  - rename(): saat nama karyawan diubah (profil sendiri atau HR), nama lama di catatan ikut diganti, termasuk
 *    nama penyetuju (approvedBy, hrApprovedBy, financeApprovedBy, dst.).
 */
class RecordNames
{
    public const OWNED = ['attendance', 'leaves', 'loans', 'overtime'];

    /** Kolom penyetuju/peninjau yang menyimpan nama orang. */
    private const PERSON_FIELDS = ['approver', 'approvedBy', 'hrApprovedBy', 'financeApprovedBy', 'rejectedBy', 'reviewedBy', 'decidedBy', 'updatedBy', 'requestedBy', 'confirmedBy', 'cancelledBy'];

    public static function ownerName(string $email): ?string
    {
        $e = self::owner($email);

        return $e && trim((string) $e->name) !== '' ? $e->name : null;
    }

    public static function owner(string $email): ?Employee
    {
        return $email === '' ? null : Employee::whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [strtolower($email)]))->first(['id', 'name', 'nik']);
    }

    public static function initials(string $name): string
    {
        $w = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(count($w) >= 2 ? mb_substr($w[0], 0, 1) . mb_substr($w[1], 0, 1) : mb_substr($w[0] ?? '', 0, 2));
    }

    /** Isi identitas pemilik catatan dari DB: nama selalu; inisial & No. karyawan untuk absensi. */
    public static function stamp(string $collection, string $email, array $d): array
    {
        if (!in_array($collection, self::OWNED, true) || !($e = self::owner($email)) || trim((string) $e->name) === '') {
            return $d;
        }
        $d['name'] = $e->name;
        // No. karyawan selalu dari DB (bukan dari isian klien) di semua catatan milik karyawan
        $d['empId'] = (string) ($e->nik ?: $e->id);
        if ($collection === 'attendance') {
            $d['initials'] = self::initials($e->name);
        }

        return $d;
    }

    public static function rename(?string $email, string $old, string $new): int
    {
        $old = trim($old);
        $new = trim($new);
        if ($old === '' || $new === '' || $old === $new) {
            return 0;
        }
        $email = strtolower((string) $email);
        // Nama lama dipakai karyawan lain juga: hanya catatan milik email ini yang diganti (penyetuju tidak bisa dibedakan)
        $shared = Employee::where('name', $old)->exists();

        $n = 0;
        foreach (DB::table('records')->whereIn('collection', self::OWNED)->get(['collection', 'id', 'owner_email', 'data']) as $r) {
            $d = json_decode($r->data, true) ?: [];
            $changed = false;
            if ($email !== '' && strtolower((string) $r->owner_email) === $email && ($d['name'] ?? null) === $old) {
                $d['name'] = $new;
                if ($r->collection === 'attendance' && isset($d['initials'])) {
                    $d['initials'] = self::initials($new);
                }
                $changed = true;
            }
            if (!$shared) {
                foreach (self::PERSON_FIELDS as $f) {
                    if (is_string($d[$f] ?? null) && preg_match('/(^|,\s*)' . preg_quote($old, '/') . '(?=$|\s*[,(])/u', $d[$f])) {
                        $d[$f] = preg_replace('/(^|,\s*)' . preg_quote($old, '/') . '(?=$|\s*[,(])/u', '${1}' . addcslashes($new, '\\$'), $d[$f]);
                        $changed = true;
                    }
                }
            }
            if ($changed) {
                DB::table('records')->where(['collection' => $r->collection, 'id' => $r->id])
                    ->update(['data' => json_encode($d), 'updated_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}
