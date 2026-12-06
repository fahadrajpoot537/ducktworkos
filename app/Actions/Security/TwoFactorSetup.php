<?php

declare(strict_types=1);

namespace App\Actions\Security;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

final class TwoFactorSetup
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $provider) {}

    /**
     * @return array{svg: string, url: string, codes: list<string>}
     */
    public function enable(User $user): array
    {
        app(EnableTwoFactorAuthentication::class)($user, true);
        $user->refresh();

        $decoded = json_decode((string) Fortify::currentEncrypter()->decrypt((string) $user->two_factor_recovery_codes), true);
        $codes = is_array($decoded) ? array_values(array_map(static fn (mixed $code): string => (string) $code, $decoded)) : [];
        $hashes = array_map(static fn (string $code): string => hash('sha256', $code), $codes);

        $user->forceFill([
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode($hashes)),
            'two_factor_confirmed_at' => null,
        ])->save();

        return [
            'svg' => $user->twoFactorQrCodeSvg(),
            'url' => $user->twoFactorQrCodeUrl(),
            'codes' => $codes,
        ];
    }

    public function confirm(User $user, string $code): void
    {
        app(ConfirmTwoFactorAuthentication::class)($user, $code);
        activity()->causedBy($user)->event('auth.two_factor_confirmed')->log('Confirmed two-factor authentication.');
    }

    public function disable(User $user, string $password): void
    {
        if ($user->is_super_admin) {
            throw ValidationException::withMessages([
                'password' => 'Platform admins cannot turn off two-factor authentication.',
            ]);
        }

        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'The password is incorrect.',
            ]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $decoded = json_decode((string) Fortify::currentEncrypter()->decrypt((string) $user->two_factor_recovery_codes), true);

        if (! is_array($decoded)) {
            return false;
        }

        /** @var list<string> $hashes */
        $hashes = array_values(array_map(static fn (mixed $hash): string => (string) $hash, $decoded));
        $needle = hash('sha256', $code);
        $index = array_search($needle, $hashes, true);

        if ($index === false) {
            return false;
        }

        unset($hashes[$index]);
        $hashes[] = hash('sha256', RecoveryCode::generate());

        $user->forceFill([
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode(array_values($hashes))),
        ])->save();

        return true;
    }

    public function verifyCode(User $user, string $code): bool
    {
        $secret = $user->two_factor_secret;

        if (! is_string($secret) || $secret === '' || $code === '') {
            return false;
        }

        return $this->provider->verify(Fortify::currentEncrypter()->decrypt($secret), $code);
    }
}
