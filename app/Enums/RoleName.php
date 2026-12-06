<?php

declare(strict_types=1);

namespace App\Enums;

enum RoleName: string
{
    case Admin = 'admin';
    case Dispatcher = 'dispatcher';
    case Technician = 'technician';
    case Accountant = 'accountant';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Dispatcher => 'Dispatcher',
            self::Technician => 'Technician',
            self::Accountant => 'Accountant',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
