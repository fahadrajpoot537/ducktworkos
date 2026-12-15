<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Enums\CompanyStatus;
use App\Enums\RoleName;
use App\Mail\CompanyWelcomeMail;
use App\Models\Company;
use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('registers a company and rolls back when the admin email already exists', function () {
    Http::fake();
    Mail::fake();
    Notification::fake();

    $this->post('/register', [
        'company_name' => 'Admin HVAC',
        'name' => 'Owner',
        'email' => 'owner@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertRedirect(route('verification.notice'));

    $company = Company::query()->where('slug', 'admin-hvac')->first();
    $user = User::query()->where('email', 'owner@example.com')->first();
    setPermissionsTeamId($company?->id);

    Mail::assertQueued(CompanyWelcomeMail::class);
    Notification::assertSentTo($user, QueuedVerifyEmail::class);

    expect($company)->not->toBeNull()
        ->and($company?->status)->toBe(CompanyStatus::Trial)
        ->and($user?->company_id)->toBe($company?->id)
        ->and($user?->hasRole(RoleName::Admin->value))->toBeTrue();

    User::factory()->create(['email' => 'taken@example.com']);

    expect(fn () => app(RegisterCompanyAction::class)->execute('Taken Co', 'Pat', 'taken@example.com', 'correct-horse-battery-staple'))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(Company::query()->where('name', 'Taken Co')->exists())->toBeFalse();
});

it('blocks an unverified user from the workspace and a suspended company at login', function () {
    Http::fake();
    Mail::fake();

    $this->post('/register', [
        'company_name' => 'Open Shop',
        'name' => 'Owner',
        'email' => 'shop@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ]);

    $this->get('/app')->assertRedirect(route('verification.notice'));

    $user = User::query()->where('email', 'shop@example.com')->firstOrFail();
    $user->forceFill(['email_verified_at' => now()])->save();
    $user->company()->first()?->update(['status' => CompanyStatus::Suspended]);

    $this->post('/logout');

    $this->post('/login', [
        'email' => 'shop@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertForbidden();
});
