<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Lemburan</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            margin: 20px;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        .header h1 {
            margin: 0;
            font-size: 18px;
        }
        .header p {
            margin: 5px 0;
            color: #666;
        }
        .filters {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .filters h3 {
            margin: 0 0 10px 0;
            font-size: 14px;
        }
        .filter-item {
            margin: 5px 0;
        }
        .employee-group {
            margin-bottom: 30px;
        }
        .employee-header {
            background-color: #e5f3ff;
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 10px;
            font-weight: bold;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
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
        .status-pending {
            background-color: #fff3cd;
            color: #856404;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
        }
        .status-approved {
            background-color: #d4edda;
            color: #155724;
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
        .text-center {
            text-align: center;
        }
        .text-right {
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>LAPORAN LEMBURAN</h1>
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
            <div class="filter-item">Status: 
                @if($filters['status'] == 'pending') Menunggu
                @elseif($filters['status'] == 'approved') Disetujui
                @elseif($filters['status'] == 'rejected') Ditolak
                @else {{ $filters['status'] }}
                @endif
            </div>
        @endif
        @if($filters['month'])
            <div class="filter-item">Bulan: 
                {{ ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$filters['month']] }}
            </div>
        @endif
    </div>

    @php $counter = 1; @endphp
    @foreach($groupedData as $employeeId => $lemburanItems)
        @php $firstItem = $lemburanItems[0]; @endphp
        <div class="employee-group">
            <div class="employee-header">
                {{ $firstItem['employee']['name'] }} - {{ $firstItem['employee']['division']['name'] ?? '' }}
            </div>
            
            <table>
                <thead>
                    <tr>
                        <th width="5%">No</th>
                        <th width="12%">Tanggal</th>
                        <th width="10%">Waktu Mulai</th>
                        <th width="10%">Waktu Selesai</th>
                        <th width="10%">Durasi</th>
                        <th width="35%">Keterangan</th>
                        <th width="10%">Status</th>
                        <th width="8%">Alasan Penolakan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($lemburanItems as $lemburan)
                    <tr>
                        <td class="text-center">{{ $counter++ }}</td>
                        <td class="text-center">{{ date('d/m/Y', strtotime($lemburan['tgl_lembur'])) }}</td>
                        <td class="text-center">{{ $lemburan['waktu_mulai'] }}</td>
                        <td class="text-center">{{ $lemburan['waktu_selesai'] }}</td>
                        <td class="text-center">{{ floor($lemburan['total_duration'] / 60) }}:{{ sprintf('%02d', $lemburan['total_duration'] % 60) }}</td>
                        <td>{{ $lemburan['keterangan_pengerjaan'] }}</td>
                        <td class="text-center">
                            <span class="status-{{ $lemburan['status'] }}">
                                @if($lemburan['status'] == 'pending') Menunggu
                                @elseif($lemburan['status'] == 'approved') Disetujui
                                @elseif($lemburan['status'] == 'rejected') Ditolak
                                @else {{ $lemburan['status'] }}
                                @endif
                            </span>
                        </td>
                        <td>{{ $lemburan['alasan_penolakan'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
</body>
</html>