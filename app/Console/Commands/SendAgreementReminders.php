<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mail\FieldNotice;
use App\Models\Company;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\ServiceAgreement;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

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
                            $email = $this->recipient($customer);

                            if ($email === null) {
                                continue;
                            }

                            $remaining = (int) $today->diffInDays(CarbonImmutable::parse($agreement->renewal_date->toDateString(), $company->timezone), false);
                            $offset = $this->matchingOffset($days, $remaining);

                            if ($offset === null) {
                                continue;
                            }

                            $key = 'agreement:'.$agreement->id.':reminder:'.$offset;
                            $existing = DB::table('notification_logs')
                                ->where('company_id', $company->id)
                                ->where('dedupe_key', $key)
                                ->value('status');

                            if ($existing === 'sent') {
                                continue;
                            }

                            if (! is_string($existing)) {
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
                            }

                            $mail = new FieldNotice(
                                'Agreement '.$agreement->number.' renewal',
                                $text,
                                'Agreement '.$agreement->number.' renews on '.$agreement->renewal_date->toDateString().'.',
                            );
                            $mail->deliveryKey = $key;

                            try {
                                Mail::to($email)->sendNow($mail);
                                DB::table('notification_logs')
                                    ->where('company_id', $company->id)
                                    ->where('dedupe_key', $key)
                                    ->update(['status' => 'sent', 'error' => null]);
                                $this->logRenewal($key, $email);
                            } catch (Throwable $exception) {
                                DB::table('notification_logs')
                                    ->where('company_id', $company->id)
                                    ->where('dedupe_key', $key)
                                    ->update(['status' => 'failed', 'error' => mb_substr($exception->getMessage(), 0, 500)]);
                            }
                        }
                    });
            }
        });

        $context->set($previous);

        return self::SUCCESS;
    }

    private function logRenewal(string $key, string $email): void
    {
        $row = new CompanyNotification;
        $row->setAttribute('event_key', $key);
        $row->setAttribute('kind', 'agreement_renewal');
        $row->setAttribute('recipient', $email);
        $row->setAttribute('status', 'sent');

        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            CompanyNotification::query()->where('event_key', $key)->where('status', '!=', 'sent')->update([
                'status' => 'sent',
                'recipient' => $email,
                'error' => null,
            ]);
        }
    }

    private function recipient(?Customer $customer): ?string
    {
        if (! $customer instanceof Customer) {
            return null;
        }

        $billing = $customer->getAttribute('billing_email');

        if (is_string($billing) && $billing !== '') {
            return $billing;
        }

        return is_string($customer->email) && $customer->email !== '' ? $customer->email : null;
    }

    /**
     * @param  list<int>  $days
     */
    private function matchingOffset(array $days, int $remaining): ?int
    {
        if ($remaining < 0) {
            return null;
        }

        $matched = null;

        foreach ($days as $offset) {
            $offset = (int) $offset;

            if ($remaining <= $offset && ($matched === null || $offset < $matched)) {
                $matched = $offset;
            }
        }

        return $matched;
    }
}
