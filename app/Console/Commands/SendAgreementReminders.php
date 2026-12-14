<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\FieldNotice;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ServiceAgreement;
use App\Services\SettingsService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class SendAgreementReminders extends Command
{
    protected $signature = 'agreements:send-reminders';

    protected $description = 'Email renewal reminders once for each configured offset.';

    public function handle(SettingsService $settings, TenantContext $context): int
    {
        $previous = $context->id();

        Company::query()->orderBy('id')->chunkById(50, function ($companies) use ($settings, $context): void {
            foreach ($companies as $company) {
                $context->set($company->id);
                $enabled = $settings->get($company, 'agreements.reminders_enabled', ['enabled' => true]);

                if (is_array($enabled) && ($enabled['enabled'] ?? true) !== true) {
                    continue;
                }

                $offsets = $settings->get($company, 'agreements.reminder_offsets', ['days' => [90, 60, 30]]);
                $days = is_array($offsets) && is_array($offsets['days'] ?? null) ? $offsets['days'] : [90, 60, 30];
                $intro = $settings->get($company, 'agreements.reminder_intro', ['text' => 'Your service agreement is coming up for renewal.']);
                $text = is_array($intro) && is_string($intro['text'] ?? null) ? $intro['text'] : 'Your service agreement is coming up for renewal.';
                $today = CarbonImmutable::now($company->timezone)->startOfDay();

                ServiceAgreement::query()
                    ->whereIn('status', ['active', 'expiring'])
                    ->orderBy('id')
                    ->chunkById(50, function ($agreements) use ($company, $days, $text, $today): void {
                        foreach ($agreements as $agreement) {
                            if ($agreement->renewal_date === null) {
                                continue;
                            }

                            $customer = Customer::query()->find($agreement->customer_id);

                            if (! $customer instanceof Customer || ! is_string($customer->email) || $customer->email === '') {
                                continue;
                            }

                            $remaining = (int) $today->diffInDays(CarbonImmutable::parse($agreement->renewal_date->toDateString(), $company->timezone), false);

                            foreach ($days as $offset) {
                                if (! is_numeric($offset) || $remaining !== (int) $offset) {
                                    continue;
                                }

                                $key = 'agreement:'.$agreement->id.':reminder:'.(int) $offset;
                                $inserted = DB::table('notification_logs')->insertOrIgnore([
                                    'company_id' => $company->id,
                                    'dedupe_key' => $key,
                                    'channel' => 'mail',
                                    'status' => 'queued',
                                    'created_at' => now(),
                                ]);

                                if ($inserted !== 1) {
                                    continue;
                                }

                                Mail::to($customer->email)->queue(new FieldNotice(
                                    'Agreement '.$agreement->number.' renewal',
                                    $text,
                                    'Agreement '.$agreement->number.' renews on '.$agreement->renewal_date->toDateString().'.',
                                ));
                            }
                        }
                    });
            }
        });

        $context->set($previous);

        return self::SUCCESS;
    }
}
