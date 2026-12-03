<!DOCTYPE html>
<html lang="id">
<body style="font-family: Arial, sans-serif; color: #222;">
<p>Halo {{ $slip['name'] }},</p>
<p>Gaji periode <strong>{{ $slip['period_label'] }}</strong> sudah dibayarkan. Slip gaji lengkap terlampir pada email ini.</p>
<table cellpadding="4">
    <tr><td>Pendapatan bruto</td><td>: Rp {{ number_format($slip['gross'], 0, ',', '.') }}</td></tr>
    @if ($slip['loan_deduction'] > 0)
        <tr><td>Cicilan pinjaman</td><td>: Rp {{ number_format($slip['loan_deduction'], 0, ',', '.') }}</td></tr>
    @endif
    <tr><td><strong>Gaji bersih diterima</strong></td><td>: <strong>Rp {{ number_format($slip['net'], 0, ',', '.') }}</strong></td></tr>
</table>
<p>Rincian lain ada di menu <em>Slip Gaji Saya</em> pada aplikasi HRIS.</p>
<p>Terima kasih,<br>Tim HR &amp; Finance {{ \App\Support\AppSettings::all()['companyName'] ?? '' }}</p>
</body>
</html>
