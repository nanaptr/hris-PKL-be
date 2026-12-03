<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 16px; text-align: center; }
        td { padding: 3px 6px; vertical-align: top; }
        .sign td { width: 33%; text-align: center; padding-top: 50px; }
    </style>
</head>
<body>
<h1>KONTRAK PINJAMAN KARYAWAN</h1>
<p>Nomor: LOAN/{{ $loan->created_at->format('Y') }}/{{ str_pad($loan->id, 5, '0', STR_PAD_LEFT) }}</p>

<p>Perusahaan memberikan pinjaman kepada karyawan berikut dengan ketentuan:</p>
<table>
    <tr><td>Nama</td><td>: {{ $loan->employee_name }}</td></tr>
    <tr><td>Posisi</td><td>: {{ $loan->position }}</td></tr>
    <tr><td>Keperluan</td><td>: {{ $loan->title }} — {{ $loan->reason }}</td></tr>
    <tr><td>Nominal pinjaman</td><td>: Rp {{ number_format($loan->approved_amount, 0, ',', '.') }}</td></tr>
    <tr><td>Tenor</td><td>: {{ $loan->tenor }} bulan</td></tr>
    <tr><td>Cicilan per bulan</td><td>: Rp {{ number_format($loan->approved_installment, 0, ',', '.') }}</td></tr>
    <tr><td>Tanggal pencairan</td><td>: {{ \Carbon\Carbon::parse($loan->disbursement_date)->format('d/m/Y') }}</td></tr>
</table>

<p>Karyawan berkewajiban melunasi pinjaman sesuai jadwal cicilan yang dicatat oleh Finance.</p>

<table class="sign" width="100%">
    <tr>
        <td>HR<br><br><br>( disetujui )</td>
        <td>Finance<br><br><br>( disetujui )</td>
        <td>C-level<br><br><br>( disetujui )</td>
    </tr>
</table>
</body>
</html>
