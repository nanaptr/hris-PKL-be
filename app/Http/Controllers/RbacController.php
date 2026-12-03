<?php

namespace App\Http\Controllers;

use App\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RbacController extends Controller
{
    // Semua pengguna yang login perlu membacanya untuk menentukan menu yang tampil.
    public function show(): JsonResponse
    {
        $r = Rbac::get();

        return response()->json(['data' => [
            'modules' => $r['modules'] ?? null,
            'isDefault' => $r === null,
            'updatedBy' => $r['updatedBy'] ?? null,
            'updatedAt' => $r['updatedAt'] ?? null,
        ]]);
    }

    // Hanya Admin.
    public function update(Request $request): JsonResponse
    {
        $rules = ['modules' => ['required', 'array']];
        foreach (Rbac::ROLES as $role) {
            $rules["modules.$role"] = ['present', 'array'];
            $rules["modules.$role.*"] = ['string', Rule::in(Rbac::MODULES)];
        }
        $data = $request->validate($rules);

        $saved = Rbac::save($data['modules'], $request->user()->email);

        return response()->json(['status' => 'success', 'message' => 'Hak akses disimpan.', 'data' => ['modules' => $saved, 'isDefault' => false]]);
    }

    // Kembalikan ke pengaturan bawaan aplikasi.
    public function reset(): JsonResponse
    {
        Rbac::reset();

        return response()->json(['status' => 'success', 'message' => 'Hak akses dikembalikan ke bawaan.', 'data' => ['modules' => null, 'isDefault' => true]]);
    }
}
