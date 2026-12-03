<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Exports\AttendanceExport;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use App\Repositories\AttendanceRepository;

class ProcessAttendanceExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $filters;
    protected $format;
    protected $filename;

    /**
     * Create a new job instance.
     *
     * @param array $filters
     * @param string $format
     * @param string $filename
     */
    public function __construct($filters, $format, $filename)
    {
        $this->filters = $filters;
        $this->format = $format;
        $this->filename = $filename;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $repository = app(AttendanceRepository::class);
        
        // Get filtered attendances for export
        $attendances = $repository->getFilteredAttendancesForExport(
            $this->filters['employeeId'],
            $this->filters['divisionId'],
            $this->filters['startDate'],
            $this->filters['endDate']
        );
        
        if ($this->format === 'excel') {
            // Export to Excel
            $storagePath = 'public/exports/' . $this->filename;
            Excel::store(new AttendanceExport($attendances), $storagePath);
        } else {
            // Export to PDF
            $pdf = Pdf::loadView('exports.attendance_report', [
                'attendances' => $attendances,
                'filters' => $this->filters,
                'date' => now()->format('Y-m-d H:i:s'),
            ]);
            
            Storage::put('public/exports/' . $this->filename, $pdf->output());
        }
    }
}