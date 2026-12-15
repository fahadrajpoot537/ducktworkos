<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\TransportTestMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendTestMail extends Command
{
    protected $signature = 'mail:test {email}';

    protected $description = 'Send one test message on the configured mail transport.';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $this->line('mailer='.config('mail.default'));
        $this->line('from='.(string) config('mail.from.address'));
        $this->line('queue='.config('queue.default'));

        try {
            Mail::to($email)->send(new TransportTestMail);
        } catch (Throwable $exception) {
            $this->error('Email could not be sent. '.$exception::class);

            return self::FAILURE;
        }

        $this->info('Test message accepted by the transport.');

        return self::SUCCESS;
    }
}
