<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class FieldNotice extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $headline,
        public readonly string $bodyText,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.field-notice');
    }
}
