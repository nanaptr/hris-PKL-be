<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8">
<style>
body{font-family:DejaVu Sans,Arial,sans-serif;font-size:12px;color:#111}
h1{font-size:16px;margin:0}h2{font-size:11px;margin:16px 0 4px;color:#555;text-transform:uppercase}
table{width:100%;border-collapse:collapse}td{padding:4px 0;border-bottom:1px solid #ddd}.r{text-align:right}
.net{margin-top:14px;padding:10px;background:#f1f5f9;font-size:14px;font-weight:bold}
</style></head>
<body>
@php $rp = fn ($n) => 'Rp ' . number_format((int) $n, 0, ',', '.'); @endphp
<div style="font-size:11px;color:#475569">{{ \App\Support\AppSettings::all()['companyName'] ?? '' }}</div>
<h1>Slip Gaji - {{ $s['period_label'] }}</h1>
<p>{{ $s['name'] }} &middot; {{ $s['position'] ?? '-' }} &middot; {{ $s['division'] ?? '-' }}<br>
Rekening: {{ trim(($s['bank'] ?? '') . ' ' . ($s['account_number'] ?? '')) ?: '-' }} &middot; PTKP: {{ $s['ptkp_status'] ?? '-' }}</p>
<h2>Pendapatan</h2>
<table>
<tr><td>Gaji pokok</td><td class="r">{{ $rp($s['base_salary']) }}</td></tr>
@if ($s['allowance'] > 0)<tr><td>Tunjangan tetap</td><td class="r">{{ $rp($s['allowance']) }}</td></tr>@endif
@if ($s['bonus'] > 0)<tr><td>Bonus / tambahan</td><td class="r">{{ $rp($s['bonus']) }}</td></tr>@endif
<tr><td><b>Total bruto</b></td><td class="r"><b>{{ $rp($s['gross']) }}</b></td></tr>
</table>
<h2>Potongan</h2>
<table>
@if ($s['absent_deduction'] > 0)<tr><td>Tidak hadir ({{ $s['absent_days_override'] ?? $s['absent_days'] }} hari)</td><td class="r">- {{ $rp($s['absent_deduction']) }}</td></tr>@endif
<tr><td>BPJS Kesehatan</td><td class="r">- {{ $rp($s['bpjs_kesehatan']) }}</td></tr>
<tr><td>BPJS JHT</td><td class="r">- {{ $rp($s['bpjs_jht']) }}</td></tr>
<tr><td>BPJS JP</td><td class="r">- {{ $rp($s['bpjs_jp']) }}</td></tr>
<tr><td>PPh 21 (TER {{ $s['ter_rate'] }}%)</td><td class="r">- {{ $rp($s['pph21']) }}</td></tr>
@if ($s['loan_deduction'] > 0)<tr><td>Cicilan pinjaman</td><td class="r">- {{ $rp($s['loan_deduction']) }}</td></tr>@endif
@if ($s['other_deduction'] > 0)<tr><td>Potongan lain</td><td class="r">- {{ $rp($s['other_deduction']) }}</td></tr>@endif
</table>
<div class="net">Gaji bersih: {{ $rp($s['net']) }}</div>
@if (!empty($s['note']))<p>Catatan: {{ $s['note'] }}</p>@endif
</body></html>
