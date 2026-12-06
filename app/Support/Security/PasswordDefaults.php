<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Validation\Rules\Password;

final class PasswordDefaults
{
    public static function rule(): Password
    {
        return Password::min((int) config('unitledger.password.min', 8))
            ->uncompromised();
    }
}
