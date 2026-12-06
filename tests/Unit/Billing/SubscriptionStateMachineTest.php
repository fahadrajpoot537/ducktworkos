<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Exceptions\InvalidSubscriptionTransition;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists the same next statuses the machine allows', function () {
    $machine = app(SubscriptionStateMachine::class);

    foreach (SubscriptionStatus::cases() as $status) {
        $choices = array_column($machine->choices($status), 'value');
        $allowed = array_map(fn (SubscriptionStatus $item): string => $item->value, $machine->allowed($status));

        expect($choices)->toBe($allowed);
    }

    expect($machine->allowed(SubscriptionStatus::Canceled))->toBe([]);
});

it('allows a trial to become active and rejects a skipped step', function () {
    [$admin] = workspace();
    $subscription = Subscription::query()->firstOrFail();
    $machine = app(SubscriptionStateMachine::class);

    expect(fn () => $machine->transition($subscription, SubscriptionStatus::Grace, 'skip'))
        ->toThrow(InvalidSubscriptionTransition::class);

    $active = $machine->transition($subscription, SubscriptionStatus::Active, 'paid');

    expect($active->status)->toBe(SubscriptionStatus::Active)
        ->and($active->events()->count())->toBe(2);
});

it('suspends the company when the subscription is suspended', function () {
    [$admin, $company] = workspace();
    $subscription = Subscription::query()->firstOrFail();

    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');

    expect($company->fresh()?->status->value)->toBe('suspended')
        ->and($company->fresh()?->suspension_reason?->value)->toBe('billing');
    $this->actingAs($admin)->get('/app')->assertForbidden();
    $this->actingAs($admin)->get('/app/settings/billing')->assertOk();

    $restored = app(SubscriptionStateMachine::class)->transition(
        $subscription->fresh() ?? $subscription,
        SubscriptionStatus::Trialing,
        'trial.restored',
        null,
        ['trial_ends_at' => now()->addDays(14)->toDateString()],
    );

    expect($restored->status)->toBe(SubscriptionStatus::Trialing)
        ->and($company->fresh()?->status->value)->toBe('active');
    $this->actingAs($admin)->get('/app')->assertOk();
});
