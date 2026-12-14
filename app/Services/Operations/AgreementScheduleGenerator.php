<?php

declare(strict_types=1);

namespace App\Services\Operations;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class AgreementScheduleGenerator
{
    /**
     * Visit dates from the start through the end, in the company timezone.
     * Month ends stay on the last valid day of the target month.
     *
     * @return list<string>
     */
    public function dates(string $start, string $end, string $cadence, int $intervalMonths, string $timezone): array
    {
        $months = match ($cadence) {
            'monthly' => 1,
            'quarterly' => 3,
            'semi_annual' => 6,
            'annual' => 12,
            'custom' => $intervalMonths,
            default => throw new InvalidArgumentException('Unknown cadence.'),
        };

        if ($months < 1) {
            throw new InvalidArgumentException('A cadence interval must be at least one month.');
        }

        $anchor = CarbonImmutable::parse($start, $timezone)->startOfDay();
        $last = CarbonImmutable::parse($end, $timezone)->startOfDay();
        $dates = [];
        $step = 0;

        while ($step < 240) {
            $cursor = $anchor->addMonthsNoOverflow($step * $months);

            if ($cursor->greaterThanOrEqualTo($last)) {
                break;
            }

            $dates[] = $cursor->toDateString();
            $step++;
        }

        return $dates;
    }
}
