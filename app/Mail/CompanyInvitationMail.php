<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CompanyInvitationMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('You have a JobPortal company invitation'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.company-invitation');
    }
}
