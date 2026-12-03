<?php

namespace App\Mail;

use App\Models\Cuti;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** CUT-06 (approval) dan CUT-07 (penolakan beserta alasan). */
class LeaveDecisionMail extends Mailable
{
    public function __construct(public Cuti $cuti, public bool $approved)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->approved ? 'Pengajuan Cuti Anda Disetujui' : 'Pengajuan Cuti Anda Ditolak'
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.leave-decision');
    }
}
