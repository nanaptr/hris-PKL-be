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

class ProcessCutiExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $cutiData;
    protected $format;
    protected $filename;
    protected $filters;

    public function __construct($cutiData, $format, $filename, $filters)
    {
        $this->cutiData = $cutiData;
        $this->format = $format;
        $this->filename = $filename;
        $this->filters = $filters;
    }

    public function handle()
    {
        try {
            // Create exports directory if it doesn't exist
            if (!Storage::exists('public/exports')) {
                Storage::makeDirectory('public/exports');
            }

            if ($this->format === 'excel') {
                $storagePath = 'public/exports/' . $this->filename;
                Excel::store(new \App\Exports\CutiExport($this->cutiData, $this->filters), $storagePath, 'local', \Maatwebsite\Excel\Excel::XLSX);
            } else {
                $pdf = Pdf::loadView('exports.cuti_report', [
                    'cutiData' => $this->cutiData,
                    'filters' => $this->filters,
                    'date' => now()->format('Y-m-d H:i:s'),
                ]);
                
                Storage::put('public/exports/' . $this->filename, $pdf->output());
            }

            \Illuminate\Support\Facades\Log::info('Cuti export completed: ' . $this->filename);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Export job failed: ' . $e->getMessage());
            throw $e;
        }
    }
}