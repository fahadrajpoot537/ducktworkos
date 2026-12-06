<?php

declare(strict_types=1);

namespace App\Support\Dates;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Calendar dates for billing use the application timezone.
 * The same instant always formats to the same day on every page.
 */
final class CalendarDate
{
    public static function format(DateTimeInterface|string|null $value): string
    {
        if ($value === null || $value === '') {
            return 'n/a';
        }

        $instant = $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse($value);

        return $instant->timezone(self::timezone())->format('j M Y');
    }

    public static function timezone(): string
    {
        $timezone = config('app.timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'UTC';
    }
}
