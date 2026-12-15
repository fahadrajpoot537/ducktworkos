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

final class InvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    public function __construct(
        public readonly string $companyName,
        public readonly string $role,
        public readonly string $expiresAt,
        public readonly string $acceptUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to Ductworkos');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invitation');
    }
}
