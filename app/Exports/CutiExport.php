<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class CutiExport implements FromCollection, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected $cutiData;
    protected $filters;

    public function __construct($cutiData, $filters)
    {
        $this->cutiData = $cutiData;
        $this->filters = $filters;
    }

    public function collection()
    {
        return collect($this->cutiData);
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Karyawan',
            'Divisi',
            'Posisi',
            'Jenis Cuti',
            'Tanggal Mulai',
            'Tanggal Selesai',
            'Durasi (Hari)',
            'Keterangan',
            'Status',
            'Tanggal Pengajuan',
            'Disetujui Oleh',
            'Catatan Persetujuan'
        ];
    }

    public function map($cuti): array
    {
        static $counter = 1;
        
        // Calculate duration in days
        $startDate = \Carbon\Carbon::parse($cuti->tanggal_mulai_cuti);
        $endDate = \Carbon\Carbon::parse($cuti->tanggal_selesai_cuti);
        $duration = $startDate->diffInDays($endDate) + 1;
        
        return [
            $counter++,
            $cuti->employee->name ?? '-',
            $cuti->employee->division->name ?? '-',
            $cuti->employee->position->name ?? '-',
            ucfirst($cuti->type),
            $startDate->format('d/m/Y'),
            $endDate->format('d/m/Y'),
            $duration . ' hari',
            $cuti->keterangan ?? '-',
            ucfirst($cuti->status),
            \Carbon\Carbon::parse($cuti->created_at)->format('d/m/Y H:i'),
            $cuti->approver->name ?? '-',
            $cuti->approval_notes ?? '-'
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0']
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                    ],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
        ];
    }

    public function title(): string
    {
        return 'Laporan Cuti';
    }
}