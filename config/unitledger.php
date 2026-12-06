<?php

declare(strict_types=1);

return [

    /*
    | Fortify serves login, password reset, email verification, and two-factor
    | routes. Company registration stays on RegisterCompanyAction.
    */
    'register_fortify_routes' => true,

    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Platform Admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    'uploads' => [
        'disk' => env('BRANDING_DISK', 'public'),
        'max_kilobytes' => 2048,
    ],

    'equipment_disk' => env('EQUIPMENT_DISK', 'local'),

    'password' => [
        'min' => 8,
    ],

    'brand' => [
        'navy' => '#011441',
        'yellow' => '#fec506',
        'white' => '#FFFFFF',
        'black' => '#000000',
    ],

    'impersonation' => [
        'ttl_minutes' => 30,
    ],

    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'rate_limits' => [
        'login_max_attempts' => 5,
        'login_decay_seconds' => 60,
        'login_decay_cap_seconds' => 900,
        'login_ip_per_minute' => 20,
        'register_per_hour' => 5,
        'password_reset_per_hour' => 5,
        'invitation_per_hour' => 30,
        'two_factor_per_minute' => 5,
        'uploads_per_minute' => 20,
        'app_per_minute' => 120,
        'seats_per_minute' => 30,
        'plan_change_per_hour' => 10,
    ],

];
