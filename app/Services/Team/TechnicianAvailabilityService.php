<?php

declare(strict_types=1);

namespace App\Services\Team;

use App\Models\Technician;
use App\Models\TechnicianAvailabilityRule;
use App\Models\TechnicianTimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class TechnicianAvailabilityService
{
    public function isAvailable(Technician $technician, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        if ($to->lessThanOrEqualTo($from)) {
            return false;
        }

        $off = $technician->timeOff()
            ->where('starts_at', '<', $to)
            ->where('ends_at', '>', $from)
            ->exists();

        if ($off) {
            return false;
        }

        /** @var Collection<int, TechnicianAvailabilityRule> $rules */
        $rules = $technician->availabilityRules()->get();

        if ($rules->isEmpty()) {
            return true;
        }

        return $this->windowFitsRules($rules, $from, $to);
    }

    /**
     * @param  Collection<int, TechnicianAvailabilityRule>  $rules
     */
    public function windowFitsRules(Collection $rules, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        $timezone = (string) ($rules->first()->timezone ?? 'UTC');
        $cursor = $from->setTimezone($timezone);
        $end = $to->setTimezone($timezone);

        while ($cursor->lessThan($end)) {
            $midnight = $cursor->addDay()->startOfDay();
            $sliceEnd = $midnight->lessThan($end) ? $midnight : $end;

            if (! $this->sliceCovered($rules, $cursor, $sliceEnd)) {
                return false;
            }

            $cursor = $sliceEnd;
        }

        return true;
    }

    /**
     * @param  Collection<int, TechnicianAvailabilityRule>  $rules
     */
    private function sliceCovered(Collection $rules, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        $weekday = (int) $start->dayOfWeekIso;
        $startClock = $start->format('H:i:s');
        $endClock = $end->format('H:i:s');

        if ($endClock === '00:00:00') {
            $endClock = '24:00:00';
        }

        $intervals = [];

        foreach ($rules as $rule) {
            if ($rule->weekday !== $weekday || ! $this->dateEffective($rule, $start->toDateString())) {
                continue;
            }

            $intervals[] = [substr((string) $rule->start_time, 0, 8), substr((string) $rule->end_time, 0, 8)];
        }

        if ($intervals === []) {
            return false;
        }

        usort($intervals, fn (array $left, array $right): int => $left[0] <=> $right[0]);

        $coveredUntil = $startClock;

        foreach ($intervals as [$open, $close]) {
            if ($open > $coveredUntil) {
                return false;
            }

            if ($close > $coveredUntil) {
                $coveredUntil = $close;
            }

            if ($coveredUntil >= $endClock) {
                return true;
            }
        }

        return $coveredUntil >= $endClock;
    }

    private function dateEffective(TechnicianAvailabilityRule $rule, string $date): bool
    {
        if ($rule->effective_from !== null && $date < $rule->effective_from->toDateString()) {
            return false;
        }

        return $rule->effective_to === null || $date <= $rule->effective_to->toDateString();
    }

    public function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $endA > $startB;
    }

    public function datesOverlap(?string $fromA, ?string $toA, ?string $fromB, ?string $toB): bool
    {
        $startA = $fromA ?? '0001-01-01';
        $endA = $toA ?? '9999-12-31';
        $startB = $fromB ?? '0001-01-01';
        $endB = $toB ?? '9999-12-31';

        return $startA <= $endB && $endA >= $startB;
    }

    public function timeOffOverlaps(Technician $technician, CarbonImmutable $starts, CarbonImmutable $ends, ?int $ignoreId = null): bool
    {
        return TechnicianTimeOff::query()
            ->where('technician_id', $technician->id)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $ends)
            ->where('ends_at', '>', $starts)
            ->exists();
    }
}
