<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

uses(RefreshDatabase::class);

it('resets a password from the emailed token', function () {
    [$user] = workspace();
    $token = Password::broker()->createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'E2e-clerk-pass-2',
        'password_confirmation' => 'E2e-clerk-pass-2',
    ])->assertRedirect('/app');

    $fresh = User::query()->findOrFail($user->id);

    expect(Hash::check('E2e-clerk-pass-2', (string) $fresh->password))->toBeTrue();
});
