<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\Company;
use App\Models\CompanyNotification;
use App\Services\SettingsResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

final class CompanyNotifier
{
    public function __construct(private readonly SettingsResolver $settings) {}

    /**
     * Records one send. A repeated key returns false and does not queue another message.
     */
    public function remember(Company $company, string $key, string $kind, ?string $email, Mailable $mail): bool
    {
        $row = new CompanyNotification;
        $row->setAttribute('event_key', $key);
        $row->setAttribute('kind', $kind);
        $row->setAttribute('recipient', $email);
        $row->setAttribute('status', 'queued');

        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $enabled = $this->settings->booleanMap($company, 'work_orders.notifications');

        if (($enabled[$kind] ?? false) !== true) {
            $row->setAttribute('status', 'skipped');
            $row->save();

            return true;
        }

        if (! is_string($email) || $email === '') {
            $this->markFailed($row, 'No recipient address.');

            return true;
        }

        try {
            Mail::to($email)->queue($mail);
        } catch (Throwable $exception) {
            $this->markFailed($row, $this->safeMessage($exception));
        }

        return true;
    }

    public function send(Company $company, string $key, string $kind, ?string $email, Mailable $mail): void
    {
        $enabled = $this->settings->booleanMap($company, 'work_orders.notifications');

        if (($enabled[$kind] ?? false) !== true) {
            return;
        }

        $row = new CompanyNotification;
        $row->setAttribute('event_key', $key);
        $row->setAttribute('kind', $kind);
        $row->setAttribute('recipient', $email);
        $row->setAttribute('status', 'queued');

        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            return;
        }

        if (! is_string($email) || $email === '') {
            $this->markFailed($row, 'No recipient address.');

            return;
        }

        try {
            Mail::to($email)->queue($mail);
        } catch (Throwable $exception) {
            $this->markFailed($row, $this->safeMessage($exception));
        }
    }

    public function markFailed(CompanyNotification $row, string $message): void
    {
        $row->setAttribute('status', 'failed');
        $row->setAttribute('error', $this->safeMessage(new RuntimeException($message)));
        $row->save();
    }

    private function safeMessage(Throwable $exception): string
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'SQLSTATE') || str_contains($message, 'stack trace')) {
            return 'The message could not be sent.';
        }

        return mb_substr($message, 0, 500);
    }
}
