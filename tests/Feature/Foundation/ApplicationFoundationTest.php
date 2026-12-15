<?php

declare(strict_types=1);

use App\Support\Database\EloquentGuard;
use App\Support\Security\LoginRateLimiter;
use App\Support\Security\PasswordDefaults;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the ductworkos marketing page at the site root', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Commercial HVAC Service Software | Ductworkos', false)
        ->assertSee('Sign in', false)
        ->assertSee('Book a demo', false);
});

it('renders unknown urls as an in-app not found page', function () {
    $this->get('/missing-page')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('status', 404));
});

it('does not expose a direct invoice file url', function () {
    $this->get('/storage/invoices/secret.pdf')->assertNotFound();
});

it('answers the health check without a remote stylesheet', function () {
    $this->get('/up')
        ->assertOk()
        ->assertSee('ok', false)
        ->assertDontSee('cdn.jsdelivr.net', false)
        ->assertDontSee('fonts.bunny.net', false);
});

it('registers the company login and registration routes', function () {
    expect(Route::has('login'))->toBeTrue()
        ->and(Route::has('login.store'))->toBeTrue()
        ->and(Route::has('register'))->toBeTrue()
        ->and(Route::has('admin.login'))->toBeTrue();
});

it('hashes passwords with argon2id', function () {
    expect(config('hashing.driver'))->toBe('argon2id')
        ->and(Hash::make('correct-horse-battery'))->toStartWith('$argon2id$');
});

it('rejects short passwords and accepts a long uncompromised password', function () {
    Http::fake();

    $short = Validator::make(
        ['password' => 'short'],
        ['password' => [PasswordDefaults::rule()]],
    );

    $long = Validator::make(
        ['password' => 'correct-horse-battery-staple'],
        ['password' => [PasswordDefaults::rule()]],
    );

    expect($short->fails())->toBeTrue()
        ->and($long->fails())->toBeFalse();
});

it('registers the named rate limiters', function () {
    foreach (['login', 'register', 'password-reset', 'invitation', 'two-factor', 'uploads', 'app', 'seats', 'plan-change', 'scan', 'service-events', 'qr', 'field-sync', 'quote-public', 'mail-test'] as $name) {
        expect(RateLimiter::limiter($name))->not->toBeNull();
    }
});

it('backs off repeated login attempts', function () {
    $limiter = app(LoginRateLimiter::class);

    expect($limiter->decaySeconds(1))->toBe(60)
        ->and($limiter->decaySeconds(5))->toBe(60)
        ->and($limiter->decaySeconds(6))->toBe(120)
        ->and($limiter->decaySeconds(7))->toBe(240)
        ->and($limiter->decaySeconds(20))->toBe(900);
});

it('enforces eloquent strict mode outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();
});

it('logs lazy loading instead of throwing when production mode is enforced', function () {
    try {
        EloquentGuard::enforce(true);

        expect(Model::preventsLazyLoading())->toBeTrue()
            ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
            ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();
    } finally {
        EloquentGuard::enforce(false);
    }
});

it('counts queries independently of the callback result', function () {
    assertQueryCount(0, function (): int {
        return 2 + 2;
    });
});
