<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('finds a customer from the top bar search and ignores a short query', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Customer::factory()->create([
        'name' => 'Priya Shah',
        'email' => 'priya.shah@example.test',
    ]);

    $this->actingAs($admin)
        ->getJson('/app/search?q=p')
        ->assertOk()
        ->assertJson(['results' => []]);

    $this->actingAs($admin)
        ->getJson('/app/search?q=priya')
        ->assertOk()
        ->assertJsonPath('results.0.type', 'Customer')
        ->assertJsonPath('results.0.label', 'Priya Shah');
});
