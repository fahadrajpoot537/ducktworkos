<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\CompanyRegistered;
use App\Mail\CompanyWelcomeMail;
use Illuminate\Support\Facades\Mail;

final class SendCompanyWelcome
{
    public function handle(CompanyRegistered $event): void
    {
        Mail::to($event->admin->email)->send(new CompanyWelcomeMail($event->company, $event->admin));
    }
}
