<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Actions\Invitations\CreateInvitationAction;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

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

    expect(User::query()->where('email', 'tech@example.com')->exists())->toBeTrue();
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
