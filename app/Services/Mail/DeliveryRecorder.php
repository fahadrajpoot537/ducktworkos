<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\CompanyNotification;
use App\Models\Invitation;
use App\Models\Scopes\CompanyScope;
use Illuminate\Support\Facades\DB;

final class DeliveryRecorder
{
    public function sent(string $key): void
    {
        if (str_starts_with($key, 'invitation:')) {
            Invitation::withoutGlobalScope(CompanyScope::class)
                ->where('ulid', substr($key, strlen('invitation:')))
                ->where('delivery_status', 'queued')
                ->update(['delivery_status' => 'sent', 'delivery_error' => null]);

            return;
        }

        if (str_starts_with($key, 'notice:')) {
            CompanyNotification::withoutGlobalScope(CompanyScope::class)
                ->whereKey((int) substr($key, strlen('notice:')))
                ->where('status', 'queued')
                ->update(['status' => 'sent', 'error' => null]);

            return;
        }

        DB::table('notification_logs')
            ->where('dedupe_key', $key)
            ->where('status', 'queued')
            ->update(['status' => 'sent', 'error' => null]);
    }

    public function failed(string $key): void
    {
        $message = 'Email could not be sent. Resend.';

        if (str_starts_with($key, 'invitation:')) {
            Invitation::withoutGlobalScope(CompanyScope::class)
                ->where('ulid', substr($key, strlen('invitation:')))
                ->where('delivery_status', 'queued')
                ->update(['delivery_status' => 'failed', 'delivery_error' => $message]);

            return;
        }

        if (str_starts_with($key, 'notice:')) {
            CompanyNotification::withoutGlobalScope(CompanyScope::class)
                ->whereKey((int) substr($key, strlen('notice:')))
                ->where('status', 'queued')
                ->update(['status' => 'failed', 'error' => $message]);

            return;
        }

        DB::table('notification_logs')
            ->where('dedupe_key', $key)
            ->where('status', 'queued')
            ->update(['status' => 'failed', 'error' => $message]);
    }
}
