<?php

namespace App\Mail;

use App\Models\Loan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** PIN-04 (kontrak + tanggal pencairan) dan PIN-05 (alasan penolakan). */
class LoanDecisionMail extends Mailable
{
    public function __construct(public Loan $loan, public bool $approved)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->approved ? 'Pengajuan Pinjaman Disetujui - Kontrak Pinjaman' : 'Pengajuan Pinjaman Ditolak'
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.loan-decision');
    }

    public function attachments(): array
    {
        if (!$this->approved) {
            return [];
        }

        return [
            Attachment::fromData(
                fn () => Pdf::loadView('pdf.loan-contract', ['loan' => $this->loan])->output(),
                'kontrak-pinjaman-' . $this->loan->id . '.pdf'
            )->withMime('application/pdf'),
        ];
    }
}
