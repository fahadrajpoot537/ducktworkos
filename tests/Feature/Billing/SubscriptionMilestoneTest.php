<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Mail\BillingNotice;
use App\Models\BillingInvoice;
use App\Models\Plan;
use App\Models\Skill;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\Technician;
use App\Models\TechnicianTimeOff;
use App\Models\User;
use App\Services\Billing\SeatCalculator;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Team\TechnicianWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/**
 * @return array<string, mixed>
 */
function technicianPayload(string $first, bool $active = true): array
{
    return [
        'first_name' => $first,
        'last_name' => 'Tech',
        'email' => strtolower($first).'@shop.test',
        'phone' => '312-555-0100',
        'employee_code' => 'T-'.$first,
        'hired_at' => '2026-01-01',
        'notes' => '',
        'active' => $active,
        'user_ulid' => '',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
        'skills' => [],
    ];
}

it('counts only active technicians and caches that count on the company', function () {
    [, $company] = workspace();
    $writer = app(TechnicianWriter::class);
    $writer->create($company, technicianPayload('Ada'), [], true);
    $writer->create($company, technicianPayload('Bea', false), [], false);

    $calculator = app(SeatCalculator::class);

    expect($calculator->activeCount($company))->toBe(1)
        ->and(Cache::get('company:'.$company->ulid.':seats'))->toBe(1)
        ->and($calculator->quote(Subscription::query()->firstOrFail(), 1)['total_cents'])->toBe(4900);
});

it('keeps an unknown login on the form and opens a trial for a company without one', function () {
    [$admin] = workspace();
    SubscriptionEvent::query()->delete();
    Subscription::query()->delete();

    $this->actingAs($admin)->post('/app/technicians', [
        ...technicianPayload('Ada'),
        'user_ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ])->assertSessionHasErrors('user_ulid');

    expect(Technician::query()->count())->toBe(0);

    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Ada'))->assertRedirect();

    expect(Subscription::query()->count())->toBe(1)
        ->and(Technician::query()->count())->toBe(1);
});

it('updates a global plan without asking it for a company id', function () {
    $plan = Plan::query()->firstOrFail();
    $platform = platformAdmin();

    $this->actingAs($platform)->put('/admin/plans/'.$plan->ulid, [
        'name' => $plan->name,
        'slug' => $plan->slug,
        'description' => $plan->description,
        'currency' => $plan->currency,
        'price_per_seat_cents' => $plan->price_per_seat_cents,
        'billing_interval' => $plan->billing_interval->value,
        'min_seats' => $plan->min_seats,
        'max_seats' => $plan->max_seats,
        'trial_days' => $plan->trial_days,
        'grace_days' => $plan->grace_days,
        'is_active' => $plan->is_active,
        'is_public' => $plan->is_public,
        'sort_order' => $plan->sort_order,
        'features' => $plan->features ?? [],
    ])->assertRedirect(route('admin.plans.index'));
});

it('lets a platform admin set a seat limit when a reason is given', function () {
    [, $company] = workspace();
    $platform = platformAdmin();

    $this->actingAs($platform)->post('/admin/subscriptions/'.$company->ulid.'/seats', [
        'seat_limit' => 2,
        'reason' => 'Cap this company at two seats.',
    ])->assertRedirect();

    $limit = Subscription::withoutGlobalScopes()->where('company_id', $company->id)->value('seat_limit');

    expect($limit)->toBe(2);

    $this->actingAs($platform)->post('/admin/subscriptions/'.$company->ulid.'/seats', [
        'seat_limit' => 3,
    ])->assertSessionHasErrors('reason');
});

it('stops a second active technician at the seat limit', function () {
    [$admin, $company] = workspace();
    Subscription::query()->firstOrFail()->forceFill(['seat_limit' => 1])->save();

    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Ada'))->assertRedirect();
    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Bea'))->assertSessionHasErrors('status');
    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Cara', false))->assertRedirect();

    expect(Technician::query()->where('status', TechnicianStatus::Active)->count())->toBe(1);

    $inactive = Technician::query()->where('status', TechnicianStatus::Inactive)->firstOrFail();
    $this->actingAs($admin)->post('/app/technicians/'.$inactive->ulid.'/activate')->assertSessionHasErrors('status');

    Technician::query()->where('status', TechnicianStatus::Active)->firstOrFail()
        ->forceFill(['status' => TechnicianStatus::Inactive, 'deactivated_at' => now()])->save();

    $this->actingAs($admin)->post('/app/technicians/'.$inactive->ulid.'/activate')->assertRedirect();
    expect(Technician::query()->where('status', TechnicianStatus::Active)->count())->toBe(1);
});

it('keeps the locked seat check from accepting two activations at the cap', function () {
    [, $company] = workspace();
    Subscription::query()->firstOrFail()->forceFill(['seat_limit' => 1])->save();
    $writer = app(TechnicianWriter::class);
    $writer->create($company, technicianPayload('Ada'), [], true);

    expect(fn () => $writer->create($company, technicianPayload('Bea'), [], true))
        ->toThrow(ValidationException::class);

    DB::transaction(function () use ($company, $writer): void {
        Subscription::query()->lockForUpdate()->first();
        expect(fn () => $writer->activate(
            $company,
            Technician::query()->create([
                'first_name' => 'Nested',
                'last_name' => 'Tech',
                'status' => TechnicianStatus::Inactive,
                'employee_code' => 'T-Nested',
            ]),
        ))->toThrow(ValidationException::class);
    });
});

it('hides another company technician, skill, availability, time off, and invoice', function () {
    [$admin, $company] = workspace('North Shop');
    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Ada'))->assertRedirect();
    $technician = Technician::query()->firstOrFail();
    $this->actingAs($admin)->put('/app/technicians/'.$technician->ulid.'/availability', [
        'rules' => [['weekday' => 1, 'start_time' => '08:00', 'end_time' => '12:00', 'effective_from' => null, 'effective_to' => null]],
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/technicians/'.$technician->ulid.'/time-off', [
        'starts_at' => '2026-12-01 09:00:00',
        'ends_at' => '2026-12-01 17:00:00',
        'type' => 'vacation',
        'note' => 'Roof day',
    ])->assertRedirect();
    $skill = $company->id;
    $skillUlid = Skill::query()->value('ulid');
    $timeOff = TechnicianTimeOff::query()->value('ulid');

    [$other] = workspace('South Shop');
    $this->flushSession();
    $response = $this->actingAs($other)->get('/app/technicians/'.$technician->ulid);
    expect([$response->status(), $response->headers->get('Location')])->toBe([404, null]);
    $this->flushSession();
    $this->actingAs($other)->put('/app/technicians/'.$technician->ulid.'/availability', ['rules' => []])->assertNotFound();
    $this->flushSession();
    $this->actingAs($other)->delete('/app/technicians/'.$technician->ulid.'/time-off/'.$timeOff)->assertNotFound();
    $this->flushSession();
    $this->actingAs($other)->put('/app/skills/'.$skillUlid, ['name' => 'Stolen', 'category' => 'X', 'is_active' => true])->assertNotFound();

    app(TenantContext::class)->set($company->id);
    $invoice = new BillingInvoice([
        'number' => 'INV-0099',
        'period_start' => '2026-11-01',
        'period_end' => '2026-12-01',
        'status' => 'open',
        'subtotal_cents' => 100,
        'tax_cents' => 0,
        'total_cents' => 100,
        'seats_billed' => 1,
        'unit_price_cents' => 100,
        'idempotency_key' => $company->id.':stolen',
    ]);
    $invoice->company_id = $company->id;
    $invoice->save();

    $super = platformAdmin();
    $this->flushSession();
    $this->actingAs($super)->post('/admin/subscriptions/'.$other->company()->firstOrFail()->ulid.'/payments', [
        'invoice_ulid' => $invoice->ulid,
        'amount' => '1.00',
        'method' => 'check',
        'reference' => '100',
        'reason' => 'Wrong company',
    ])->assertNotFound();

    expect($skill)->toBeInt();
});

it('does not let a technician manage seats and keeps the list query count flat', function () {
    [$admin, $company] = workspace();
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);

    $this->actingAs($technician)->get('/app/technicians')->assertForbidden();
    $this->actingAs($technician)->post('/app/technicians', technicianPayload('Ada'))->assertForbidden();
    $this->flushSession();
    $this->actingAs($admin)->get('/app/settings/billing')->assertOk();
    $this->flushSession();
    $this->actingAs($technician)->get('/app/settings/billing')->assertForbidden();

    $this->flushSession();
    $this->actingAs($admin)->post('/app/technicians', technicianPayload('Ada'))->assertRedirect();
    $count = function () use ($admin): int {
        $this->flushSession();
        $admin->unsetRelations();
        Cache::flush();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get('/app/technicians')->assertOk();

        return count(DB::getQueryLog());
    };
    $small = $count();
    foreach (['Bea', 'Cara', 'Dina'] as $name) {
        $this->actingAs($admin)->post('/app/technicians', technicianPayload($name, false))->assertRedirect();
    }
    expect($count())->toBe($small);
});

it('refuses a self role change and a lower role assigning admin', function () {
    [$admin, $company] = workspace();
    $this->actingAs($admin)->put('/app/users/'.$admin->ulid, [
        'role' => 'dispatcher',
        'status' => 'disabled',
    ])->assertSessionHasErrors('role');

    $lead = User::factory()->forCompany($company)->create();
    setPermissionsTeamId($company->id);
    $role = Role::query()->where('company_id', $company->id)->where('name', 'dispatcher')->firstOrFail();
    $role->givePermissionTo('users.update');
    app(ProvisionCompany::class)->assign($lead, RoleName::Dispatcher);

    $target = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($target, RoleName::Technician);

    $this->flushSession();
    $response = $this->actingAs($lead)->from('/app/users')->put('/app/users/'.$target->ulid, [
        'role' => 'admin',
        'status' => 'active',
    ]);
    expect($response->status())->toBe(302);
    $response->assertSessionHasErrors('role');
});

it('logs out a session whose version was bumped', function () {
    [$admin] = workspace();

    $this->actingAs($admin)->withSession(['session_version' => 0])->get('/app')->assertOk();
    $admin->forceFill(['session_version' => 1])->save();
    $this->actingAs($admin)->withSession(['session_version' => 0])->get('/app')->assertForbidden();
});

it('keeps an existing subscription price when the plan price changes', function () {
    workspace();
    $subscription = Subscription::query()->firstOrFail();
    $snapshot = $subscription->price_per_seat_cents_snapshot;
    Plan::query()->whereKey($subscription->plan_id)->update(['price_per_seat_cents' => 9900]);

    expect($subscription->fresh()?->price_per_seat_cents_snapshot)->toBe($snapshot)
        ->and($snapshot)->not->toBe(9900);
});

it('advances an ended trial once and ignores a second run', function () {
    Mail::fake();
    [$admin] = workspace();
    $subscription = Subscription::query()->firstOrFail();
    $subscription->forceFill(['trial_ends_at' => now()->subDay()])->save();

    Artisan::call('subscriptions:advance');
    $subscription->refresh();

    expect($subscription->status)->toBe(SubscriptionStatus::Grace);
    $events = SubscriptionEvent::query()->where('reason', 'grace.started')->count();

    Artisan::call('subscriptions:advance');

    expect(SubscriptionEvent::query()->where('reason', 'grace.started')->count())->toBe($events)
        ->and($subscription->fresh()?->status)->toBe(SubscriptionStatus::Grace);
    Mail::assertNotQueued(BillingNotice::class);
    expect($admin->exists)->toBeTrue();
});

it('opens a billing period when a trial becomes active and invoices that period once', function () {
    Mail::fake();
    workspace();
    $subscription = Subscription::query()->firstOrFail();
    $trialEnds = now()->subDay()->startOfSecond();
    $subscription->forceFill(['trial_ends_at' => $trialEnds])->save();

    $active = app(SubscriptionStateMachine::class)->transition(
        $subscription->fresh() ?? $subscription,
        SubscriptionStatus::Active,
        'paid',
    );

    expect($active->current_period_start?->toDateTimeString())->toBe($trialEnds->toDateTimeString())
        ->and($active->current_period_end?->toDateTimeString())->toBe($trialEnds->copy()->addMonth()->toDateTimeString());

    $periodEnd = $active->current_period_end;
    expect($periodEnd)->not->toBeNull();

    try {
        Carbon::setTestNow($periodEnd->copy()->addMinute());

        Artisan::call('billing:generate');
        expect(Artisan::output())->toContain('Checked 1, generated 1, skipped 0.');

        Artisan::call('billing:generate');
        $second = Artisan::output();
        expect($second)->toContain('Checked 1, generated 0, skipped 1.')
            ->and($second)->toContain('period not ended');
    } finally {
        Carbon::setTestNow();
    }

    expect(BillingInvoice::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('issues one invoice for a due period and does not duplicate it', function () {
    Mail::fake();
    workspace();
    $subscription = Subscription::query()->firstOrFail();
    $subscription->forceFill([
        'status' => SubscriptionStatus::Active,
        'current_period_start' => now()->subMonth(),
        'current_period_end' => now()->subDay(),
    ])->save();

    $subscription->refresh();
    expect($subscription->status->value)->toBe('active')
        ->and($subscription->current_period_end?->lessThanOrEqualTo(now()))->toBeTrue();

    Artisan::call('billing:generate');
    Artisan::call('billing:generate');

    expect(BillingInvoice::query()->withoutGlobalScopes()->count())->toBe(1);
    Mail::assertQueued(BillingNotice::class);
});
