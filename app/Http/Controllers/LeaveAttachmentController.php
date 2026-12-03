<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Lampiran cuti (surat dokter)
class LeaveAttachmentController extends Controller
{
    private const DIR = 'leave-attachments';

    private function record(string $id): object
    {
        $row = DB::table('records')->where(['collection' => 'leaves', 'id' => $id])->first();
        abort_unless($row, 404, 'Pengajuan cuti tidak ditemukan. Coba lagi beberapa detik setelah pengajuan terkirim.');

        return $row;
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $row = $this->record($id);
        $me = strtolower((string) $request->user()->email);
        abort_unless(strtolower((string) $row->owner_email) === $me, 403, 'Hanya pemohon yang bisa mengunggah lampiran cuti.');
        $request->validate(
            ['file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:2048'],
            ['file.mimes' => 'Lampiran harus berupa gambar (JPG/PNG/WebP) atau PDF.', 'file.max' => 'Ukuran lampiran maksimal 2 MB.']
        );

        $d = json_decode($row->data, true) ?: [];
        abort_if(in_array($d['status'] ?? '', ['Rejected', 'Cancelled'], true), 422, 'Pengajuan yang ditolak atau dibatalkan tidak bisa diberi lampiran.');
        // Setelah ACC final, surat dokter yang sudah ada tidak bisa diganti (hanya boleh menyusulkan bila belum ada)
        abort_if(($d['status'] ?? '') === 'ACC HR Final' && !empty($d['attachmentPath']), 422,
            'Pengajuan sudah disetujui final; lampiran yang sudah ada tidak bisa diganti. Hubungi HR bila perlu koreksi.');

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '_', $id);
        if (!empty($d['attachmentPath'])) {
            Storage::disk('local')->delete($d['attachmentPath']);
        }
        $path = $file->storeAs(self::DIR, "{$safe}.{$ext}", 'local');

        $d['attachment'] = mb_substr($file->getClientOriginalName(), 0, 150);
        $d['attachmentPath'] = $path;
        $d['attachmentMime'] = $file->getMimeType();
        $d['attachmentAt'] = now()->toIso8601String();
        DB::table('records')->where(['collection' => 'leaves', 'id' => $id])->update(['data' => json_encode($d), 'updated_at' => now()]);

        return response()->json(['status' => 'success', 'data' => $d]);
    }

    public function show(Request $request, string $id)
    {
        $row = $this->record($id);
        $d = json_decode($row->data, true) ?: [];
        abort_unless($this->canView($request, $row, $d), 403, 'Anda tidak berhak melihat lampiran ini.');
        $path = (string) ($d['attachmentPath'] ?? '');
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404, 'Lampiran belum diunggah.');

        return Storage::disk('local')->response($path, $d['attachment'] ?? basename($path), [
            'Content-Type' => $d['attachmentMime'] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function canView(Request $request, object $row, array $d): bool
    {
        $user = $request->user();
        $me = strtolower((string) $user->email);
        $owner = strtolower((string) $row->owner_email);
        if ($me === $owner || in_array($user->role(), ['hr', 'c_level'], true)) {
            return true;
        }
        if ($user->role() !== 'atasan') {
            return false;
        }
        if (in_array($me, array_map('strtolower', (array) ($d['approverEmails'] ?? [])), true) || strtolower((string) ($d['approvedByEmail'] ?? '')) === $me) {
            return true;
        }
        $div = fn (string $mail) => Employee::whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$mail]))->value('division_id');
        $mine = $div($me);

        return $mine !== null && $mine === $div($owner);
    }
}
