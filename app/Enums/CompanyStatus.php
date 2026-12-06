<?php

declare(strict_types=1);

namespace App\Enums;

enum CompanyStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Trial = 'trial';
}
