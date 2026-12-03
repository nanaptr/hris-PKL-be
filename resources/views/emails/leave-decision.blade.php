<!DOCTYPE html>
<html lang="id">
<body style="font-family: Arial, sans-serif; color: #222;">
<p>Halo {{ $cuti->employee->name }},</p>

@if ($approved)
    <p>Pengajuan cuti Anda telah <strong>disetujui</strong>.</p>
@else
    <p>Mohon maaf, pengajuan cuti Anda <strong>ditolak</strong>.</p>
@endif

<table cellpadding="4">
    <tr><td>Judul</td><td>: {{ $cuti->judul ?? '-' }}</td></tr>
    <tr><td>Jenis</td><td>: {{ ucfirst($cuti->type) }}</td></tr>
    <tr><td>Tanggal</td><td>: {{ $cuti->tanggal_mulai_cuti->format('d/m/Y') }} - {{ $cuti->tanggal_selesai_cuti->format('d/m/Y') }} ({{ $cuti->days }} hari kerja)</td></tr>
    @if ($approved && $cuti->type === 'tahunan')
        <tr><td>Sisa cuti tahunan</td><td>: {{ $cuti->employee->sisa_cuti }} hari</td></tr>
    @endif
</table>

@unless ($approved)
    <p><strong>Alasan penolakan:</strong> {{ $cuti->approval_notes ?: '-' }}</p>
@endunless

<p>Terima kasih,<br>Tim HR {{ \App\Support\AppSettings::all()['companyName'] ?? '' }}</p>
</body>
</html>
