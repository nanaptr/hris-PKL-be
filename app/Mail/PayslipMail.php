<?php

namespace App\Mail;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

// Email slip gaji saat Finance menandai gaji sudah dibayar
class PayslipMail extends Mailable
{
    public function __construct(public array $slip)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Gaji ' . $this->slip['period_label'] . ' Sudah Dibayarkan - Slip Gaji');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payslip');
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => Pdf::loadView('pdf.payslip', ['s' => $this->slip])->output(),
                'slip-gaji-' . $this->slip['period'] . '.pdf'
            )->withMime('application/pdf'),
        ];
    }
}
