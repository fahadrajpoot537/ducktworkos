<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\EquipmentStatus;
use App\Enums\RoleName;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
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
            ->has('attention')
            ->has('operations.schedule')
            ->has('operations.statuses')
            ->has('operations.visits.months', 12)
            ->has('operations.warranties.aging', 4)
            ->has('operations.failures')
            ->where('subscription.amount', fn (string $amount): bool => str_contains($amount, '.') && ! str_contains($amount, 'cents')));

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
            ->has('flags', 1)
            ->has('operations.statuses'));
});

it('puts today\'s service visit on the company dashboard schedule', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $unit = Equipment::factory()->create();

    EquipmentServiceEvent::query()->create([
        'equipment_id' => $unit->id,
        'event_type' => 'visit',
        'occurred_at' => now(),
        'summary' => 'Coil inspection',
        'is_failure' => false,
        'recorded_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('operations.schedule.rows', function (mixed $rows): bool {
                $titles = collect($rows)->flatMap(fn (array $row): array => array_column($row['events'], 'title'));

                return $titles->contains('Coil inspection');
            }));
});
