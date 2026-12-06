<?php

declare(strict_types=1);

namespace App\Enums;

enum WarrantyState: string
{
    case None = 'none';
    case Active = 'active';
    case ExpiringSoon = 'expiring_soon';
    case Expired = 'expired';
}
