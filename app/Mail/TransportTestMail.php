<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class TransportTestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ductworkos mail test');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.field-notice', with: [
            'headline' => 'Mail test',
            'bodyText' => 'This message confirms the mail transport is accepting mail.',
        ]);
    }
}
