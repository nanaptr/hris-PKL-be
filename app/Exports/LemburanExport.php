<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class LemburanExport implements FromCollection, WithHeadings, WithMapping, WithTitle, WithStyles, WithEvents
{
    protected $groupedData;
    protected $filters;
    protected $rowNumber = 0;

    public function __construct($groupedData, $filters)
    {
        $this->groupedData = $groupedData;
        $this->filters = $filters;
    }

    public function collection()
    {
        $flatData = collect();
        
        // Convert array data back to objects for processing
        foreach ($this->groupedData as $employeeId => $lemburanItems) {
            foreach ($lemburanItems as $lemburan) {
                // Convert array back to object-like structure
                $flatData->push((object) $lemburan);
            }
        }
        
        return $flatData;
    }

    public function headings(): array
    {
        return [
            'No',
            'Nama Karyawan',
            'Divisi',
            'Posisi',
            'Tanggal Lembur',
            'Waktu Mulai',
            'Waktu Selesai',
            'Durasi (Menit)',
            'Durasi (Jam:Menit)',
            'Keterangan',
            'Status',
            'Alasan Penolakan'
        ];
    }

    public function map($lemburan): array
    {
        $this->rowNumber++;
        
        $hours = floor($lemburan->total_duration / 60);
        $minutes = $lemburan->total_duration % 60;
        $durationFormatted = sprintf('%d:%02d', $hours, $minutes);

        return [
            $this->rowNumber,
            $lemburan->employee['name'] ?? '',
            $lemburan->employee['division']['name'] ?? '',
            $lemburan->employee['position']['name'] ?? '',
            $lemburan->tgl_lembur ? date('d/m/Y', strtotime($lemburan->tgl_lembur)) : '',
            $lemburan->waktu_mulai ?? '',
            $lemburan->waktu_selesai ?? '',
            $lemburan->total_duration ?? 0,
            $durationFormatted,
            $lemburan->keterangan_pengerjaan ?? '',
            $this->getStatusLabel($lemburan->status),
            $lemburan->alasan_penolakan ?? ''
        ];
    }

    private function getStatusLabel($status)
    {
        switch ($status) {
            case 'pending':
                return 'Menunggu';
            case 'approved':
                return 'Disetujui';
            case 'rejected':
                return 'Ditolak';
            default:
                return $status;
        }
    }

    public function title(): string
    {
        return 'Laporan Lemburan';
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => ['bold' => true],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E5E7EB']
                ]
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function(AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                
                // Auto-size columns
                foreach (range('A', 'L') as $column) {
                    $sheet->getColumnDimension($column)->setAutoSize(true);
                }
                
                // Add borders
                $lastRow = $sheet->getHighestRow();
                $sheet->getStyle('A1:L' . $lastRow)->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => '000000'],
                        ],
                    ],
                ]);
                
                // Center align headers
                $sheet->getStyle('A1:L1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            },
        ];
    }
}