<!DOCTYPE html>
<html>
<head>
    <title>Laporan Cuti</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
        }
        .filters {
            margin-bottom: 20px;
            background-color: #f8f9fa;
            padding: 10px;
            border-radius: 5px;
        }
        .filter-item {
            margin: 5px 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        .text-center {
            text-align: center;
        }
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
        }
        .status-approved {
            background-color: #d1edff;
            color: #0c5460;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
        }
        .status-rejected {
            background-color: #f8d7da;
            color: #721c24;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>LAPORAN CUTI</h1>
        <p>Tanggal Export: {{ $date }}</p>
    </div>

    <div class="filters">
        <h3>Filter yang Diterapkan:</h3>
        @if($filters['division_id'])
            <div class="filter-item">Divisi: {{ \App\Models\Division::find($filters['division_id'])->name ?? 'Tidak ditemukan' }}</div>
        @endif
        @if($filters['employee_id'])
            <div class="filter-item">Karyawan: {{ \App\Models\Employee::find($filters['employee_id'])->name ?? 'Tidak ditemukan' }}</div>
        @endif
        @if($filters['status'])
            <div class="filter-item">Status: {{ ucfirst($filters['status']) }}</div>
        @endif
        @if($filters['type'])
            <div class="filter-item">Jenis: {{ ucfirst($filters['type']) }}</div>
        @endif
        @if($filters['start_date'] && $filters['end_date'])
            <div class="filter-item">Periode: {{ \Carbon\Carbon::parse($filters['start_date'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($filters['end_date'])->format('d/m/Y') }}</div>
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th class="text-center">No</th>
                <th>Nama Karyawan</th>
                <th>Divisi</th>
                <th>Jenis Cuti</th>
                <th class="text-center">Tanggal Mulai</th>
                <th class="text-center">Tanggal Selesai</th>
                <th class="text-center">Durasi</th>
                <th>Keterangan</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($cutiData as $index => $cuti)
                @php
                    $startDate = \Carbon\Carbon::parse($cuti->tanggal_mulai_cuti);
                    $endDate = \Carbon\Carbon::parse($cuti->tanggal_selesai_cuti);
                    $duration = $startDate->diffInDays($endDate) + 1;
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td>{{ $cuti->employee->name ?? '-' }}</td>
                    <td>{{ $cuti->employee->division->name ?? '-' }}</td>
                    <td>{{ ucfirst($cuti->type) }}</td>
                    <td class="text-center">{{ $startDate->format('d/m/Y') }}</td>
                    <td class="text-center">{{ $endDate->format('d/m/Y') }}</td>
                    <td class="text-center">{{ $duration }} hari</td>
                    <td>{{ $cuti->keterangan ?? '-' }}</td>
                    <td class="text-center">
                        <span class="status-{{ $cuti->status }}">{{ ucfirst($cuti->status) }}</span>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div style="margin-top: 20px;">
        <p><strong>Total Data:</strong> {{ count($cutiData) }} record</p>
    </div>
</body>
</html>