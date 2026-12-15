<?php

declare(strict_types=1);

use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('does not seed demo jobs for any company other than local Northwind', function () {
    workspace();

    $this->artisan('northwind:seed-demo')->assertSuccessful();

    expect(WorkOrder::query()->where('title', 'like', 'Demo %')->count())->toBe(0);
});
