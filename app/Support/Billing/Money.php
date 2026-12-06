<?php

declare(strict_types=1);

namespace App\Support\Billing;

use InvalidArgumentException;

final readonly class Money
{
    public function __construct(public int $cents)
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }
    }

    public static function ofCents(int $cents): self
    {
        return new self($cents);
    }

    /**
     * Convert a dollar amount once. "49.00" becomes 4900 and "19.99" becomes 1999.
     */
    public static function centsFromMajor(string $amount): int
    {
        $amount = trim($amount);

        if (preg_match('/^(?:0|[1-9]\d{0,8})(?:\.(\d{1,2}))?$/', $amount, $matches) !== 1) {
            throw new InvalidArgumentException('Enter the amount in dollars, such as 49.00.');
        }

        $whole = (int) explode('.', $amount, 2)[0];
        $fraction = str_pad($matches[1] ?? '', 2, '0');
        $cents = ($whole * 100) + (int) $fraction;

        if ($cents < 1) {
            throw new InvalidArgumentException('Enter an amount greater than zero.');
        }

        return $cents;
    }

    public static function majorFromCents(int $cents): string
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function multiply(int $factor): self
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('A money factor cannot be negative.');
        }

        return new self($this->cents * $factor);
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function format(string $currency = 'USD'): string
    {
        $whole = intdiv($this->cents, 100);
        $fraction = $this->cents % 100;

        return $currency.' '.number_format($whole).'.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
    }
}
