<?php

declare(strict_types=1);

namespace App\Enums;

enum ServiceEventType: string
{
    case Installed = 'installed';
    case Visit = 'visit';
    case Repair = 'repair';
    case Maintenance = 'maintenance';
    case RefrigerantLog = 'refrigerant_log';
    case WarrantyClaim = 'warranty_claim';
    case Note = 'note';
    case Moved = 'moved';
    case StatusChanged = 'status_changed';
    case Replaced = 'replaced';
    case FlagChanged = 'flag_changed';
    case Correction = 'correction';
}
