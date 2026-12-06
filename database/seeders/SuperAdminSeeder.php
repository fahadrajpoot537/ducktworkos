<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('unitledger.super_admin.email');
        $password = config('unitledger.super_admin.password');
        $name = config('unitledger.super_admin.name');

        $email = is_string($email) ? trim($email) : '';
        $password = is_string($password) ? $password : '';
        $name = is_string($name) && $name !== '' ? $name : 'Platform Admin';

        if ($email === '' || $password === '') {
            if (app()->isProduction()) {
                throw new RuntimeException('SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD must be set in production.');
            }

            return;
        }

        $minimum = (int) config('unitledger.password.min', 8);

        if (strlen($password) < $minimum && app()->isProduction()) {
            throw new RuntimeException('SUPER_ADMIN_PASSWORD must be at least '.$minimum.' characters.');
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing instanceof User) {
            $existing->forceFill([
                'is_super_admin' => true,
                'email_verified_at' => $existing->email_verified_at ?? now(),
                'status' => UserStatus::Active,
            ])->save();

            return;
        }

        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'status' => UserStatus::Active,
            'locale' => 'en',
        ]);
        $user->forceFill([
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ]);
        $user->save();
    }
}
