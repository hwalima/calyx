<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class BillingDocumentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        private array $details
    ) {
    }

    public function build()
    {
        $mail = $this->view('mail.billing-document')
            ->subject($this->details['subject'])
            ->with('content', $this->details);

        if (!empty($this->details['pdf'])) {
            $mail->attachData(
                $this->details['pdf'],
                $this->details['filename'],
                ['mime' => 'application/pdf']
            );
        }

        return $mail;
    }
}
