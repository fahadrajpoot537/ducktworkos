<?php

declare(strict_types=1);

use App\Support\Billing\Money;

it('keeps money in integer cents', function () {
    $total = Money::ofCents(4900)->multiply(3)->add(Money::ofCents(100));

    expect($total->cents)->toBe(14800)
        ->and($total->format('USD'))->toBe('USD 148.00');
});

it('rejects negative money', function () {
    expect(fn () => Money::ofCents(-1))->toThrow(InvalidArgumentException::class);
});
