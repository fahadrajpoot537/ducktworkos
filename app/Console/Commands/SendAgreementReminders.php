<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\FieldNotice;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ServiceAgreement;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class SendAgreementReminders extends Command
{
    protected $signature = 'agreements:send-reminders';

    protected $description = 'Email renewal reminders once for each configured offset.';

    public function handle(SettingsResolver $settings, TenantContext $context): int
    {
        $previous = $context->id();

        Company::query()->orderBy('id')->chunkById(50, function ($companies) use ($settings, $context): void {
            foreach ($companies as $company) {
                $context->set($company->id);

                if (! $settings->boolean($company, 'agreements.reminders_enabled')) {
                    continue;
                }

                $days = $settings->integerList($company, 'agreements.reminder_offsets');
                $text = $settings->text($company, 'agreements.reminder_intro');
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
                                if ($remaining !== $offset) {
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

                                $mail = new FieldNotice(
                                    'Agreement '.$agreement->number.' renewal',
                                    $text,
                                    'Agreement '.$agreement->number.' renews on '.$agreement->renewal_date->toDateString().'.',
                                );
                                $mail->deliveryKey = $key;
                                Mail::to($customer->email)->queue($mail);
                            }
                        }
                    });
            }
        });

        $context->set($previous);

        return self::SUCCESS;
    }
}
