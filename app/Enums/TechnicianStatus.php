<?php

declare(strict_types=1);

namespace App\Enums;

enum TechnicianStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
