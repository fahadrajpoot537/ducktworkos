<?php

declare(strict_types=1);

namespace App\Enums;

enum EquipmentStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case NeedsService = 'needs_service';
    case Decommissioned = 'decommissioned';
    case Replaced = 'replaced';
    case Retired = 'retired';
}
