<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

// Satu-satunya tempat yang menentukan "siapa boleh melihat data siapa"
class AccessScope
{
    /** @return array<int>|null  null = tanpa batas (HR) */
    public static function employeeIds(User $user): ?array
    {
        $employee = $user->employee;
        if (!$employee) {
            return [];
        }

        if ($user->isHr()) {
            return null;
        }

        if ($user->isAtasan() || $user->isCLevel()) {
            return Employee::where('division_id', $employee->division_id)->pluck('id')->all();
        }

        return [$employee->id];
    }

    public static function canViewEmployee(User $user, int|string $employeeId): bool
    {
        $ids = self::employeeIds($user);

        return $ids === null || in_array((int) $employeeId, $ids, true);
    }

    /**
     * Email karyawan yang menjadi tim seorang atasan/PM, sama dengan cara FE menentukan penyetuju cuti
     * (src/stores/requests.js approversForEmployee): satu departemen (meta karyawan, atau divisi di DB),
     * ditambah bawahan lewat rantai atasan (nama atasan di meta karyawan, maks. 3 tingkat). Termasuk dirinya sendiri.
     *
     * @return array<string>
     */
    public static function teamEmails(User $user): array
    {
        $me = strtolower((string) $user->email);
        $people = DB::table('users')
            ->join('employees', 'employees.user_id', '=', 'users.id')
            ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
            ->get(['users.email', 'employees.name', 'divisions.name as division'])
            ->mapWithKeys(fn ($p) => [strtolower($p->email) => ['name' => strtolower(trim((string) $p->name)), 'division' => (string) $p->division]])
            ->all();
        $meta = DB::table('records')->where('collection', 'employeeMeta')->get(['id', 'data'])
            ->mapWithKeys(fn ($r) => [strtolower($r->id) => json_decode($r->data, true) ?: []])->all();

        $deptOf = function (string $email) use ($people, $meta) {
            $d = trim((string) ($meta[$email]['department'] ?? ''));
            if ($d !== '') return strtolower($d);
            $div = strtolower(trim((string) ($people[$email]['division'] ?? '')));
            return ['operational' => 'ops', 'administration' => 'admin'][$div] ?? $div;
        };
        $managerOf = function (string $email) use ($meta) {
            $m = strtolower(trim((string) ($meta[$email]['manager'] ?? '')));
            return in_array($m, ['', 'tanpa atasan', '-', '—'], true) ? '' : $m;
        };
        $byName = [];
        foreach ($people as $email => $p) {
            if ($p['name'] !== '') $byName[$p['name']] = $email;
        }

        $myName = $people[$me]['name'] ?? '';
        $myDept = $deptOf($me);
        $out = [$me];
        foreach (array_keys($people) as $email) {
            if ($email === $me) continue;
            if ($myDept !== '' && $deptOf($email) === $myDept) {
                $out[] = $email;
                continue;
            }
            $name = $managerOf($email);
            $seen = [];
            for ($i = 0; $i < 3 && $name !== '' && !isset($seen[$name]); $i++) {
                if ($name === $myName) {
                    $out[] = $email;
                    break;
                }
                $seen[$name] = true;
                $boss = $byName[$name] ?? null;
                $name = $boss ? $managerOf($boss) : '';
            }
        }
        return array_values(array_unique($out));
    }

    /** Batasi query pada kolom employee tertentu sesuai scope user. */
    public static function apply(Builder $query, User $user, string $column = 'employee_id'): Builder
    {
        $ids = self::employeeIds($user);

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }
}
