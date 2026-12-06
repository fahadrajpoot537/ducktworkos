<?php

declare(strict_types=1);

namespace App\Actions\Security;

use App\Models\User;
use App\Support\Security\PasswordDefaults;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final class UpdateUserPassword implements UpdatesUserPasswords
{
    /**
     * @param  array<string, string>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', PasswordDefaults::rule()],
        ])->validateWithBag('updatePassword');

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        Auth::logoutOtherDevices($input['password']);

        activity()->causedBy($user)->event('auth.password')->log('Changed password.');
    }
}
