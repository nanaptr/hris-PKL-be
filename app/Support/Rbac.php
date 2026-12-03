<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// Hak akses menu per peran yang diatur Admin dari web (halaman Pengguna & Peran)
class Rbac
{
    public const KEY = 'rbacModules';

    public const ROLES = ['Admin', 'HR', 'Finance', 'PM', 'Manager', 'Employee'];

    public const MODULES = ['dashboard', 'attendance', 'leave', 'loans', 'payroll', 'employees', 'users-roles', 'reports', 'system-settings'];

    /** Modul yang tidak boleh dimatikan: tanpa ini Admin bisa mengunci dirinya sendiri dari halaman pengaturan. */
    public const LOCKED = [
        '*' => ['dashboard'],
        'Admin' => ['users-roles', 'system-settings'],
    ];

    public static function locked(string $role): array
    {
        return array_values(array_unique(array_merge(self::LOCKED['*'], self::LOCKED[$role] ?? [])));
    }

    public static function get(): ?array
    {
        $row = DB::table('app_settings')->where('key', self::KEY)->first();
        if (!$row) {
            return null;
        }
        $v = json_decode($row->value, true) ?: [];

        return [
            'modules' => $v['modules'] ?? null,
            'updatedBy' => $v['updatedBy'] ?? null,
            'updatedAt' => $row->updated_at,
        ];
    }

    /** Simpan (modul yang terkunci selalu ikut aktif). */
    public static function save(array $modules, ?string $by): array
    {
        $clean = [];
        foreach (self::ROLES as $role) {
            $list = array_values(array_intersect(self::MODULES, array_merge($modules[$role] ?? [], self::locked($role))));
            $clean[$role] = $list;
        }
        DB::table('app_settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => json_encode(['modules' => $clean, 'updatedBy' => $by]), 'updated_at' => now(), 'created_at' => now()]
        );

        return $clean;
    }

    public static function reset(): void
    {
        DB::table('app_settings')->where('key', self::KEY)->delete();
    }
}
