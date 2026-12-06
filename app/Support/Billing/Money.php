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
