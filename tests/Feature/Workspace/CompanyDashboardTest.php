<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\EquipmentStatus;
use App\Enums\RoleName;
use App\Models\Equipment;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the company admin dashboard and hides admin data from a technician', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Equipment::factory()->create(['status' => EquipmentStatus::NeedsService]);

    $this->actingAs($admin)
        ->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Dashboard')
            ->where('counts.users', 1)
            ->where('counts.flagged', 1)
            ->where('actions.invite', true)
            ->where('actions.customer', true)
            ->has('subscription')
            ->has('team', 4)
            ->has('activity')
            ->has('flags', 1)
            ->has('attention'));

    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $this->flushSession();

    $this->actingAs($technician)
        ->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Dashboard')
            ->where('counts.customers', 1)
            ->where('counts.flagged', 1)
            ->where('counts.users', null)
            ->where('counts.technicians', null)
            ->where('counts.invitations', null)
            ->where('subscription', null)
            ->where('team', null)
            ->where('activity', null)
            ->where('actions.invite', false)
            ->where('actions.customer', false)
            ->where('actions.technician', false)
            ->has('flags', 1));
});
