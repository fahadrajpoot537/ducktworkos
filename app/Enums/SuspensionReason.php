<?php

declare(strict_types=1);

namespace App\Enums;

enum SuspensionReason: string
{
    case Billing = 'billing';
    case Manual = 'manual';
}
