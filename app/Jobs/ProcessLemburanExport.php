<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Barryvdh\DomPDF\Facade\Pdf;

class ProcessLemburanExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $groupedData;
    protected $format;
    protected $filename;
    protected $filters;

    public function __construct($groupedData, $format, $filename, $filters)
    {
        $this->groupedData = $groupedData;
        $this->format = $format;
        $this->filename = $filename;
        $this->filters = $filters;
    }

    public function handle()
    {
        if ($this->format === 'excel') {
            // Export to Excel
            $storagePath = 'public/exports/' . $this->filename;
            Excel::store(new \App\Exports\LemburanExport($this->groupedData, $this->filters), $storagePath);
        } else {
            // Export to PDF
            $pdf = Pdf::loadView('exports.lemburan_report', [
                'groupedData' => $this->groupedData,
                'filters' => $this->filters,
                'date' => now()->format('Y-m-d H:i:s'),
            ]);
            
            Storage::put('public/exports/' . $this->filename, $pdf->output());
        }
    }
}