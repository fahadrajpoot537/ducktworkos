<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('hides the platform from a company user', function () {
    Http::fake();
    Mail::fake();
    $user = app(RegisterCompanyAction::class)->execute('Tenant Co', 'Owner', 'tenant@example.com', 'correct-horse-battery-staple');
    $user->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($user)->get('/admin')->assertNotFound();
});

it('impersonates a company admin, writes an audit row, and expires', function () {
    Http::fake();
    Mail::fake();
    $admin = app(RegisterCompanyAction::class)->execute('Impersonated Co', 'Owner', 'imp@example.com', 'correct-horse-battery-staple');
    $admin->forceFill(['email_verified_at' => now()])->save();
    $company = $admin->company()->firstOrFail();
    $super = platformAdmin();

    $this->actingAs($super)
        ->post('/admin/companies/'.$company->ulid.'/impersonate')
        ->assertRedirect(route('app.dashboard'));

    expect(Activity::query()->where('event', 'impersonation.started')->exists())->toBeTrue();

    $this->get('/app')->assertOk();

    Carbon::setTestNow(now()->addMinutes(31));
    $this->get('/app')->assertRedirect(route('admin.dashboard'));
    Carbon::setTestNow();
});

it('will not impersonate a company whose only admin is a super admin', function () {
    Http::fake();
    Mail::fake();
    $admin = app(RegisterCompanyAction::class)->execute('Mixed Co', 'Owner', 'mixed@example.com', 'correct-horse-battery-staple');
    $admin->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])->save();
    $company = $admin->company()->firstOrFail();

    $this->actingAs(platformAdmin())
        ->from('/admin/companies/'.$company->ulid)
        ->post('/admin/companies/'.$company->ulid.'/impersonate')
        ->assertSessionHasErrors('company');
});

it('refuses to deactivate the last platform admin', function () {
    $super = platformAdmin();

    $this->actingAs($super)
        ->from('/admin/users')
        ->post('/admin/users/'.$super->ulid.'/deactivate')
        ->assertSessionHasErrors('user');

    expect($super->fresh()?->status->value)->toBe('active');
});

it('fills the platform dashboard from live company records', function () {
    workspace();
    $super = platformAdmin();

    $this->actingAs($super)
        ->get('/admin')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('metrics.companies', 1)
            ->where('metrics.trial', 1)
            ->where('metrics.active', 0)
            ->where('metrics.suspended', 0)
            ->where('metrics.users', 1)
            ->where('metrics.seats', 0)
            ->where('subscriptions.trialing', 1)
            ->has('aging', 4)
            ->has('revenue', 12)
            ->has('attention')
            ->has('metrics.plans'));
});

it('keeps the platform dashboard query count stable as companies grow', function () {
    $super = platformAdmin();
    Cache::flush();
    $first = adminQueries(fn () => $this->actingAs($super)->get('/admin')->assertOk());

    Http::fake();
    Mail::fake();
    app(RegisterCompanyAction::class)->execute('Extra Co', 'Owner', 'extra@example.com', 'correct-horse-battery-staple');

    Cache::flush();
    $second = adminQueries(fn () => $this->actingAs($super)->get('/admin')->assertOk());

    expect($first)->toBe($second);
});

function adminQueries(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $callback();

        return count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
}
