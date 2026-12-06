<?php

declare(strict_types=1);

use App\Enums\ReplacementFlag;
use App\Enums\WarrantyState;
use App\Services\Equipment\ReplacementFlagEvaluator;
use App\Services\Equipment\WarrantyStatus;
use Carbon\Carbon;

it('recommends replacement when age reaches the life of the unit', function () {
    $result = (new ReplacementFlagEvaluator)->evaluate(15, 15, 0, 3, false, 80, false);

    expect($result['flag'])->toBe(ReplacementFlag::Recommended)
        ->and($result['reasons'][0]['code'])->toBe('AGE_EXCEEDED');
});

it('watches a unit that has reached the configured age percent', function () {
    $result = (new ReplacementFlagEvaluator)->evaluate(12, 15, 0, 3, false, 80, false);

    expect($result['flag'])->toBe(ReplacementFlag::Watch)
        ->and($result['reasons'][0]['code'])->toBe('AGE_NEAR');
});

it('raises repeat failures to recommended at the threshold and watch one below', function () {
    $evaluator = new ReplacementFlagEvaluator;

    expect($evaluator->evaluate(1, 15, 3, 3, false, 80, false)['flag'])->toBe(ReplacementFlag::Recommended)
        ->and($evaluator->evaluate(1, 15, 2, 3, false, 80, false)['flag'])->toBe(ReplacementFlag::Watch);
});

it('watches phased-out refrigerant and skips the age rule without an install date', function () {
    $evaluator = new ReplacementFlagEvaluator;
    $phased = $evaluator->evaluate(1, 15, 0, 3, true, 80, false);
    $missing = $evaluator->evaluate(null, 15, 0, 3, false, 80, true);

    expect($phased['flag'])->toBe(ReplacementFlag::Watch)
        ->and($phased['reasons'][0]['code'])->toBe('PHASED_OUT_REFRIGERANT')
        ->and($missing['flag'])->toBe(ReplacementFlag::None)
        ->and($missing['missing_install_date'])->toBeTrue();
});

it('keeps warranty active through the end of the expiry day in the company timezone', function () {
    $status = new WarrantyStatus;
    $expiry = Carbon::parse('2026-12-03');

    expect($status->forDates($expiry, null, Carbon::parse('2026-12-03 23:00:00', 'America/Chicago'), 'America/Chicago', 60))->toBe(WarrantyState::ExpiringSoon)
        ->and($status->forDates($expiry, null, Carbon::parse('2026-12-04 00:30:00', 'America/Chicago'), 'America/Chicago', 60))->toBe(WarrantyState::Expired)
        ->and($status->forDates(Carbon::parse('2027-06-01'), null, Carbon::parse('2026-12-03', 'America/Chicago'), 'America/Chicago', 60))->toBe(WarrantyState::Active)
        ->and($status->forDates(null, null, Carbon::parse('2026-12-03'), 'UTC', 60))->toBe(WarrantyState::None);
});
