<?php

declare(strict_types=1);

namespace App\Actions\Security;

use App\Models\User;
use App\Support\Security\PasswordDefaults;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final class ResetUserPassword implements ResetsUserPasswords
{
    /**
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => ['required', 'string', 'confirmed', PasswordDefaults::rule()],
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        activity()->causedBy($user)->event('auth.password')->log('Reset password.');
    }
}
