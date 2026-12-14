<?php

declare(strict_types=1);

namespace App\Support\Billing;

use InvalidArgumentException;

final class Cents
{
    public static function tax(int $subtotal, int $basisPoints): int
    {
        if ($subtotal < 0 || $basisPoints < 0) {
            throw new InvalidArgumentException('Tax inputs cannot be negative.');
        }

        return intdiv($subtotal * $basisPoints, 10000);
    }

    public static function line(int $unitCents, string $quantity): int
    {
        if ($unitCents < 0) {
            throw new InvalidArgumentException('A unit price cannot be negative.');
        }

        if (! is_numeric($quantity) || preg_match('/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/', $quantity) !== 1) {
            throw new InvalidArgumentException('Quantity must be a decimal with up to 3 places.');
        }

        $product = bcmul((string) $unitCents, $quantity, 4);
        [$whole, $fraction] = array_pad(explode('.', $product, 2), 2, '0');
        $cents = (int) $whole;

        if ((int) substr(str_pad($fraction, 1, '0'), 0, 1) >= 5) {
            $cents++;
        }

        return $cents;
    }

    public static function labor(int $minutes, int $hourlyRateCents): int
    {
        if ($minutes < 0 || $hourlyRateCents < 0) {
            throw new InvalidArgumentException('Labor inputs cannot be negative.');
        }

        $product = $minutes * $hourlyRateCents;
        $cents = intdiv($product, 60);

        if (($product % 60) >= 30) {
            $cents++;
        }

        return $cents;
    }

    public static function marginPercent(int $valueCents, int $costCents): ?float
    {
        if ($valueCents === 0) {
            return null;
        }

        return (($valueCents - $costCents) / $valueCents) * 100;
    }
}
