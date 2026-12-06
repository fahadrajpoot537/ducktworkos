<?php

declare(strict_types=1);

namespace App\Support\Companies;

use App\Models\Company;
use Illuminate\Support\Str;

final class SlugGenerator
{
    /**
     * @var list<string>
     */
    private const RESERVED = [
        'admin', 'app', 'api', 'www', 'login', 'register', 'logout', 'mail',
        'smtp', 'ftp', 'support', 'help', 'billing', 'dashboard', 'static',
        'assets', 'storage', 'horizon', 'telescope', 'sanctum', 'invitation',
        'invitations', 'invite', 'password', 'up', 'health', 'two-factor',
        'user', 'users', 'companies', 'company',
    ];

    public function make(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '' || in_array($base, self::RESERVED, true)) {
            $base = $base === '' ? 'company' : $base.'-company';
        }

        $slug = $base;
        $suffix = 2;

        while (Company::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
