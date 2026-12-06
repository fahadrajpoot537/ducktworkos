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

it('converts a dollar amount to cents once', function () {
    expect(Money::centsFromMajor('49.00'))->toBe(4900)
        ->and(Money::centsFromMajor('19.99'))->toBe(1999)
        ->and(Money::centsFromMajor('0.01'))->toBe(1)
        ->and(Money::ofCents(4900)->format('USD'))->toBe('USD 49.00')
        ->and(Money::majorFromCents(4900))->toBe('49.00')
        ->and(Money::centsFromMajor(Money::majorFromCents(1999)))->toBe(1999);
});

it('rejects dollar amounts that are empty, zero, or more precise than cents', function () {
    expect(fn () => Money::centsFromMajor('0.00'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::centsFromMajor('49.001'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::centsFromMajor(''))->toThrow(InvalidArgumentException::class);
});
