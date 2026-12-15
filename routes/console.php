<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('subscriptions:advance')->hourly()->withoutOverlapping();
Schedule::command('billing:generate')->dailyAt('02:15')->withoutOverlapping();
Schedule::command('equipment:refresh-flags')->dailyAt('03:10')->withoutOverlapping();
Schedule::command('equipment:purge-files')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('agreements:generate-work-orders')->dailyAt('04:10')->withoutOverlapping();
Schedule::command('agreements:send-reminders')->dailyAt('04:25')->withoutOverlapping();
Schedule::command('quotes:expire')->dailyAt('04:40')->withoutOverlapping();
