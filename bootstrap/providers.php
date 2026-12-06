<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;

$providers = [
    AppServiceProvider::class,
];

if (class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)) {
    $providers[] = App\Providers\TelescopeServiceProvider::class;
}

return $providers;
