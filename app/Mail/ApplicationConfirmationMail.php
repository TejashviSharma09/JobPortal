<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class ApplicationConfirmationMail extends Mailable
{
    public function build(): self
    {
        return $this->subject(__('Application received'))->text('mail.application-confirmation');
    }
}
