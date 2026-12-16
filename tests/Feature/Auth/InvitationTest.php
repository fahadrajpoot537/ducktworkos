<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Actions\Invitations\CreateInvitationAction;
use App\Enums\TechnicianStatus;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\Technician;
use App\Models\User;
use App\Services\Billing\SeatCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('stores only a hash and rejects an expired, reused, or wrong-email invitation', function () {
    Http::fake();
    Mail::fake();

    $admin = app(RegisterCompanyAction::class)->execute(
        'Invite Shop',
        'Owner',
        'owner-invite@example.com',
        'correct-horse-battery-staple',
    );
    $admin->forceFill(['email_verified_at' => now()])->save();
    $company = $admin->company()->firstOrFail();
    app(TenantContext::class)->set($company->id);

    app(CreateInvitationAction::class)->execute($company, $admin, 'queued@example.com', 'technician');
    Mail::assertSent(InvitationMail::class);
    $stored = Invitation::query()->where('email', 'queued@example.com')->firstOrFail();
    expect($stored->token_hash)->toHaveLength(64)->not->toBe('queued@example.com');

    $plain = str_repeat('b', 40);
    $invitation = new Invitation([
        'email' => 'tech@example.com',
        'role' => 'technician',
        'expires_at' => now()->addDay(),
    ]);
    $invitation->token_hash = hash('sha256', $plain);
    $invitation->save();

    $url = URL::temporarySignedRoute('invitations.accept', now()->addHour(), [
        'invitation' => $invitation->ulid,
        'token' => $plain,
    ]);

    $this->post($url, [
        'token' => $plain,
        'name' => 'Tech',
        'email' => 'someone-else@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertSessionHasErrors('email');

    $invitation->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->post($url, [
        'token' => $plain,
        'name' => 'Tech',
        'email' => 'tech@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertSessionHasErrors('token');

    $invitation->forceFill(['expires_at' => now()->addDay(), 'accepted_at' => null])->save();
    $this->post($url, [
        'token' => $plain,
        'name' => 'Tech',
        'email' => 'tech@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertRedirect(route('app.dashboard'));

    $this->post('/logout');
    $this->post($url, [
        'token' => $plain,
        'name' => 'Tech',
        'email' => 'tech@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertSessionHasErrors('token');

    app(TenantContext::class)->set($company->id);
    $login = User::query()->where('email', 'tech@example.com')->first();
    $technician = Technician::query()->where('email', 'tech@example.com')->first();

    expect($login)->not->toBeNull()
        ->and($technician)->not->toBeNull()
        ->and($technician?->user_id)->toBe($login?->id)
        ->and($technician?->status)->toBe(TechnicianStatus::Active);

    $this->actingAs($admin)->get('/app/technicians')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('technicians.data.0.email', 'tech@example.com'));

    $this->actingAs($admin)->get('/app/work-orders')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('technicians.0.name', 'Tech'));

    $this->flushSession();
    $this->actingAs($login)->get(route('app.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('auth.user.company_name', 'Invite Shop'));
});

it('lists a new invitation and shows an accept link without a mailbox', function () {
    Http::fake();
    Mail::fake();

    $admin = app(RegisterCompanyAction::class)->execute(
        'Seat Shop',
        'Owner',
        'seats@example.com',
        'correct-horse-battery-staple',
    );
    $admin->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($admin)->post('/app/users/invitations', [
        'email' => 'dispatch@example.com',
        'role' => 'dispatcher',
    ])->assertRedirect()->assertSessionHas('invite_url');

    $this->actingAs($admin)->get('/app/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations.0.email', 'dispatch@example.com')
            ->where('flash.invite_url', fn (mixed $url): bool => is_string($url) && str_contains($url, '/invitations/')));
});

it('locks a disabled user out of the workspace', function () {
    Http::fake();
    Mail::fake();

    $user = app(RegisterCompanyAction::class)->execute(
        'Closed Shop',
        'Owner',
        'closed@example.com',
        'correct-horse-battery-staple',
    );
    $user->forceFill([
        'email_verified_at' => now(),
        'status' => 'disabled',
    ])->save();

    $this->post('/login', [
        'email' => 'closed@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertForbidden();
});

it('keeps a revoked invitation out of the open list and in the history', function () {
    Http::fake();
    Mail::fake();

    $admin = app(RegisterCompanyAction::class)->execute(
        'Revoke Shop',
        'Owner',
        'revoke-owner@example.com',
        'correct-horse-battery-staple',
    );
    $admin->forceFill(['email_verified_at' => now()])->save();
    app(TenantContext::class)->set($admin->company()->firstOrFail()->id);

    $this->actingAs($admin)->post('/app/users/invitations', [
        'email' => 'revoked-user@example.com',
        'role' => 'dispatcher',
    ])->assertRedirect();

    $invitation = Invitation::query()->where('email', 'revoked-user@example.com')->firstOrFail();

    $this->actingAs($admin)->delete('/app/invitations/'.$invitation->ulid)->assertRedirect();

    $this->actingAs($admin)->get('/app/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('invitations', 0)
            ->where('revoked_invitations.0.email', 'revoked-user@example.com')
            ->where('revoked_invitations.0.role', 'dispatcher'));

    expect($invitation->fresh()?->revoked_at)->not->toBeNull();
});

it('does not add a billable seat when a dispatcher or accountant accepts', function () {
    Http::fake();
    Mail::fake();

    $admin = app(RegisterCompanyAction::class)->execute(
        'Seat Shop Two',
        'Owner',
        'seat-owner@example.com',
        'correct-horse-battery-staple',
    );
    $admin->forceFill(['email_verified_at' => now()])->save();
    $company = $admin->company()->firstOrFail();
    $urls = [];

    foreach (['dispatcher' => 'dispatch-seat@example.com', 'accountant' => 'books-seat@example.com'] as $role => $email) {
        $response = $this->actingAs($admin)->post('/app/users/invitations', [
            'email' => $email,
            'role' => $role,
        ])->assertRedirect()->assertSessionHas('invite_url');

        $urls[$role] = [
            'email' => $email,
            'url' => (string) $response->getSession()->get('invite_url'),
        ];
    }

    app(TenantContext::class)->set($company->id);
    Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    $seats = app(SeatCalculator::class);
    expect($seats->countFromDatabase($company->id))->toBe(1);

    foreach ($urls as $role => $invite) {
        $query = [];
        parse_str((string) parse_url($invite['url'], PHP_URL_QUERY), $query);

        $this->post($invite['url'], [
            'token' => $query['token'] ?? '',
            'name' => 'Invited '.$role,
            'email' => $invite['email'],
            'password' => 'correct-horse-battery-staple',
            'password_confirmation' => 'correct-horse-battery-staple',
        ])->assertRedirect(route('app.dashboard'));
    }

    app(TenantContext::class)->set($company->id);

    expect($seats->countFromDatabase($company->id))->toBe(1)
        ->and(Technician::query()->count())->toBe(1)
        ->and(User::query()->whereIn('email', ['dispatch-seat@example.com', 'books-seat@example.com'])->count())->toBe(2);
});

it('invites a technician from the technicians page and links that login after they accept', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);

    $response = $this->actingAs($admin)->post('/app/technicians', [
        'first_name' => 'Terry',
        'last_name' => 'Tech',
        'email' => 'terry.invite@example.com',
        'phone' => '',
        'employee_code' => '',
        'hired_at' => '',
        'notes' => '',
        'active' => true,
        'user_ulid' => '',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
        'skills' => [],
    ])->assertRedirect()->assertSessionHas('invite_url');

    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('terry.invite@example.com'));

    app(TenantContext::class)->set($company->id);
    $technician = Technician::query()->where('email', 'terry.invite@example.com')->firstOrFail();
    $login = User::query()->where('email', 'terry.invite@example.com')->firstOrFail();

    expect($technician->user_id)->toBe($login->id);

    $url = (string) $response->getSession()->get('invite_url');
    $this->post('/logout');
    $this->post('/login', [
        'email' => 'terry.invite@example.com',
        'password' => 'correct-horse-battery-staple',
    ])->assertRedirect(route('app.dashboard'));

    $query = [];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    unset($query['signature']);
    $path = (string) parse_url($url, PHP_URL_PATH);
    $this->post('/logout');
    $this->get($path.'?'.http_build_query($query))->assertOk();
    $this->post($url, [
        'token' => $query['token'] ?? '',
        'name' => 'Terry Tech',
        'email' => 'terry.invite@example.com',
        'password' => 'correct-horse-battery-staple',
        'password_confirmation' => 'correct-horse-battery-staple',
    ])->assertRedirect(route('app.dashboard'));

    app(TenantContext::class)->set($company->id);
    $technician = Technician::query()->where('email', 'terry.invite@example.com')->firstOrFail();
    $login = User::query()->where('email', 'terry.invite@example.com')->firstOrFail();

    expect($technician->user_id)->toBe($login->id)
        ->and($login->hasRole('technician'))->toBeTrue();
});
