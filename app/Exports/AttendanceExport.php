<?php

namespace App\Exports;

use App\Models\Attendance;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Carbon\Carbon;

class AttendanceExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $attendances;

    public function __construct($attendances)
    {
        $this->attendances = $attendances;
    }

    public function collection()
    {
        return $this->attendances;
    }

    public function headings(): array
    {
        return [
            'No',
            'Employee Name',
            'Division',
            'Position',
            'Date',
            'Check In',
            'Check Out',
            'Work Duration',
            'Status',
            'Work Type',
        ];
    }

    public function map($attendance): array
    {
        static $i = 0;
        return [
            ++$i,
            $attendance->employee->name ?? '-',
            $attendance->employee->division->name ?? '-',
            $attendance->employee->position->name ?? '-',
            Carbon::parse($attendance->date)->format('Y-m-d'),
            $attendance->check_in_time ?? '-',
            $attendance->check_out_time ?? '-',
            $attendance->work_duration ?? '-',
            ucfirst($attendance->status),
            ucfirst($attendance->work_type ?? '-'),
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}