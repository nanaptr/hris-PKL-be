<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    // Kolom data pribadi yang boleh diisi pemilik akun
    public const SELF_FIELDS = ['place_of_birth', 'birth_date', 'gender', 'religion', 'education', 'address', 'emergency_contact'];
    // Kolom data administrasi: hanya dibaca di profil
    public const ADMIN_FIELDS = ['npwp', 'bpjs_tk', 'bpjs_kesehatan', 'bank', 'account_number', 'employee_grade', 'level'];

    public function show(Request $request): JsonResponse
    {
        $e = $request->user()->employee()->first();
        return response()->json(['status' => 'success', 'data' => $this->payload($e)]);
    }

    public function update(Request $request): JsonResponse
    {
        $e = $request->user()->employee()->first();
        abort_unless($e, 404, 'Data karyawan tidak ditemukan.');

        $v = $request->validate([
            // Nama tampil di banyak halaman HR/Admin: karakter HTML ditolak (cegah skrip tersisip lewat nama)
            'name' => ['sometimes', 'string', 'min:2', 'max:191', 'not_regex:/[<>"`{}\\\\]/'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:15'],
            'photo' => ['sometimes', 'nullable', 'string', 'max:1500000', 'regex:/^(data:image\/(png|jpe?g|webp);base64,[A-Za-z0-9+\/=]+)?$/'],
            'place_of_birth' => ['sometimes', 'nullable', 'string', 'max:255'],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'gender' => ['sometimes', 'nullable', 'in:Laki-Laki,Perempuan,other'],
            'religion' => ['sometimes', 'nullable', 'string', 'max:191'],
            'education' => ['sometimes', 'nullable', 'string', 'max:191'],
            'address' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'emergency_contact' => ['sometimes', 'nullable', 'string', 'max:191'],
        ], [
            'name.not_regex' => 'Nama tidak boleh mengandung karakter < > " ` { } atau \\.',
            'photo.regex' => 'Foto harus berupa gambar PNG, JPG, atau WEBP.',
            'birth_date.before' => 'Tanggal lahir harus sebelum hari ini.',
            'birth_date.date' => 'Tanggal lahir tidak valid.',
            'gender.in' => 'Jenis kelamin tidak valid.',
            'max' => ':attribute terlalu panjang (maks. :max karakter).',
        ], [
            'place_of_birth' => 'Tempat lahir', 'religion' => 'Agama', 'education' => 'Pendidikan', 'address' => 'Alamat',
            'emergency_contact' => 'Kontak darurat', 'phone' => 'Nomor telepon', 'name' => 'Nama',
        ]);

        $row = [];
        if (array_key_exists('name', $v)) {
            $row['name'] = trim($v['name']);
        }
        if (array_key_exists('phone', $v)) {
            $row['phone_number'] = $v['phone'] ?: null;
        }
        if (array_key_exists('photo', $v)) {
            $row['photo_url'] = $v['photo'] ?: null;
        }
        foreach (self::SELF_FIELDS as $k) {
            if (array_key_exists($k, $v)) {
                $row[$k] = is_string($v[$k]) ? (trim($v[$k]) ?: null) : $v[$k];
            }
        }
        if ($row) {
            $e->update($row);
        }

        return response()->json(['status' => 'success', 'data' => $this->payload($e->fresh())]);
    }

    private function payload($e): array
    {
        $data = [
            'email' => strtolower((string) request()->user()?->email),
            'name' => $e?->name,
            'phone' => $e?->phone_number,
            'photo' => $e && str_starts_with((string) $e->photo_url, 'data:image/') ? $e->photo_url : null,
        ];
        foreach (array_merge(self::SELF_FIELDS, self::ADMIN_FIELDS) as $k) {
            $val = $e?->{$k};
            if ($k === 'birth_date' && $val) {
                $val = $val instanceof \DateTimeInterface ? $val->format('Y-m-d') : substr((string) $val, 0, 10);
            }
            $data[$k] = $val;
        }
        return $data;
    }
}
