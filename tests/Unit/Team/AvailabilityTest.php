<?php

declare(strict_types=1);

use App\Models\TechnicianAvailabilityRule;
use App\Services\Team\TechnicianAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

it('detects overlapping weekly rules and fits a window inside them', function () {
    $service = app(TechnicianAvailabilityService::class);

    expect($service->timesOverlap('08:00', '12:00', '11:00', '13:00'))->toBeTrue()
        ->and($service->timesOverlap('08:00', '10:00', '10:00', '12:00'))->toBeFalse();

    $rule = new TechnicianAvailabilityRule([
        'weekday' => 1,
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'timezone' => 'UTC',
    ]);

    $inside = $service->windowFitsRules(
        new Collection([$rule]),
        CarbonImmutable::parse('2026-11-23 09:00:00', 'UTC'),
        CarbonImmutable::parse('2026-11-23 10:00:00', 'UTC'),
    );
    $outside = $service->windowFitsRules(
        new Collection([$rule]),
        CarbonImmutable::parse('2026-11-23 07:00:00', 'UTC'),
        CarbonImmutable::parse('2026-11-23 09:00:00', 'UTC'),
    );

    expect($inside)->toBeTrue()->and($outside)->toBeFalse();
});
