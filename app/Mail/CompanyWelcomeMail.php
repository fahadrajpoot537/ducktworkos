<?php

declare(strict_types=1);

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class CompanyWelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    public function __construct(
        public readonly Company $company,
        public readonly User $admin,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to Ductworkos');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.company-welcome');
    }
}
