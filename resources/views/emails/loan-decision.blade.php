<!DOCTYPE html>
<html lang="id">
<body style="font-family: Arial, sans-serif; color: #222;">
<p>Halo {{ $loan->employee_name }},</p>

@if ($approved)
    <p>Pengajuan pinjaman Anda <strong>disetujui</strong>. Kontrak pinjaman terlampir pada email ini.</p>
    <table cellpadding="4">
        <tr><td>Judul</td><td>: {{ $loan->title ?? '-' }}</td></tr>
        <tr><td>Nominal disetujui</td><td>: Rp {{ number_format($loan->approved_amount, 0, ',', '.') }}</td></tr>
        <tr><td>Tenor</td><td>: {{ $loan->tenor }} bulan</td></tr>
        <tr><td>Cicilan per bulan</td><td>: Rp {{ number_format($loan->approved_installment, 0, ',', '.') }}</td></tr>
        <tr><td>Tanggal pencairan</td><td>: {{ \Carbon\Carbon::parse($loan->disbursement_date)->format('d/m/Y') }}</td></tr>
    </table>
@else
    <p>Mohon maaf, pengajuan pinjaman Anda <strong>ditolak</strong>.</p>
    <p><strong>Alasan penolakan:</strong> {{ $loan->rejection_reason ?: '-' }}</p>
@endif

<p>Terima kasih,<br>Tim HR &amp; Finance {{ \App\Support\AppSettings::all()['companyName'] ?? '' }}</p>
</body>
</html>
