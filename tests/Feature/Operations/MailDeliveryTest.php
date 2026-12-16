<?php

declare(strict_types=1);

use App\Actions\Invitations\CreateInvitationAction;
use App\Mail\BillingNotice;
use App\Mail\CompanyWelcomeMail;
use App\Mail\FieldNotice;
use App\Mail\InvitationMail;
use App\Mail\QuoteMail;
use App\Mail\ServiceInvoiceMail;
use App\Mail\TransportTestMail;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Invitation;
use App\Models\Project;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Services\Mail\DeliveryRecorder;
use App\Services\Operations\CompanyNotifier;
use App\Services\Operations\ProjectWorkflow;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('queues an invitation once and shows a failed delivery instead of sent', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);

    $invitation = app(CreateInvitationAction::class)->execute($company, $admin, 'new-tech@example.com', 'technician');

    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('new-tech@example.com'));
    Mail::assertSent(InvitationMail::class, 1);
    expect($invitation->fresh()?->getAttribute('delivery_status'))->toBe('sent');

    $invitation->forceFill(['delivery_status' => 'queued'])->save();
    app(DeliveryRecorder::class)->failed('invitation:'.$invitation->ulid);

    $this->actingAs($admin)->get('/app/users')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations.0.delivery_status', 'failed')
            ->where('invitations.0.delivery_error', 'Email could not be sent. Resend.'));
});

it('marks a delivered invitation sent and does not send a second copy for the same notice', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $invitation = Invitation::query()->where('email', '!=', '')->first();

    if (! $invitation instanceof Invitation) {
        $invitation = app(CreateInvitationAction::class)->execute($company, $admin, 'again@example.com', 'technician');
    }

    app(DeliveryRecorder::class)->sent('invitation:'.$invitation->ulid);
    app(DeliveryRecorder::class)->failed('invitation:'.$invitation->ulid);

    expect($invitation->fresh()?->getAttribute('delivery_status'))->toBe('sent');

    $notifier = app(CompanyNotifier::class);
    $mail = new FieldNotice('Job assigned', 'Job WO-1', 'You are assigned.');
    $notifier->remember($company, 'job:1:assigned', 'job_assigned', 'tech@example.com', $mail);
    $notifier->remember($company, 'job:1:assigned', 'job_assigned', 'tech@example.com', new FieldNotice('Job assigned', 'Job WO-1', 'You are assigned.'));

    Mail::assertQueued(FieldNotice::class, 1);
});

it('queues verification and password reset, and does not email a two-factor code', function () {
    [$user] = workspace();
    Mail::fake();
    Notification::fake();

    $user->sendEmailVerificationNotification();
    $this->post('/forgot-password', ['email' => $user->email])->assertSessionDoesntHaveErrors();

    Notification::assertSentTo($user, QueuedVerifyEmail::class);
    Notification::assertSentTo($user, QueuedResetPassword::class);
    Notification::assertCount(2);

    Mail::assertNothingOutgoing();
    expect(new InvitationMail('Northwind', 'technician', 'tomorrow', 'https://example.test'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new CompanyWelcomeMail($user->company()->firstOrFail(), $user))->toBeInstanceOf(ShouldQueue::class)
        ->and(new BillingNotice('Subject', 'Headline', 'Body'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new QuoteMail('Subject', 'Headline', 'Body'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new ServiceInvoiceMail('Subject', 'Headline', 'Body', 'local', 'x.pdf', 'x.pdf'))->toBeInstanceOf(ShouldQueue::class)
        ->and(new TransportTestMail)->not->toBeInstanceOf(ShouldQueue::class);
});

it('emails a project once when cost passes the threshold and not when it lands on it', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $project = new Project(['title' => 'Roof']);
    $project->setAttribute('number', 'PR-00001');
    $project->setAttribute('customer_id', $customer->id);
    $project->setAttribute('origin', 'manual');
    $project->setAttribute('status', 'approved');
    $project->setAttribute('approved_budget_cents', 10000);
    $project->save();

    $workflow = app(ProjectWorkflow::class);
    $workflow->recordCost($project, 'labor', 'On the line', '1', 11000, now()->toDateString(), 'manual', 1);
    Mail::assertNotQueued(FieldNotice::class);

    $workflow->recordCost($project, 'labor', 'One cent over', '1', 1, now()->toDateString(), 'manual', 2);
    $workflow->recordCost($project, 'labor', 'Still over', '1', 1, now()->toDateString(), 'manual', 3);

    Mail::assertQueued(FieldNotice::class, fn (FieldNotice $mail): bool => $mail->hasTo($admin->email));
    Mail::assertQueued(FieldNotice::class, 1);
    expect(Activity::query()->where('event', 'mail.test')->count())->toBe(0);
});

it('shows mail diagnostics and sends one audited test message', function () {
    $admin = platformAdmin();

    $this->actingAs($admin)->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('mail.mailer', config('mail.default'))
            ->where('mail.from', config('mail.from.address'))
            ->where('mail.queue', config('queue.default'))
            ->has('mail.failed_jobs')
            ->has('mail.failed_notifications'));

    Mail::fake();
    $this->actingAs($admin)->post('/admin/settings/mail-test', ['email' => 'ops@example.com'])
        ->assertRedirect()
        ->assertSessionHas('success', 'Test email sent.');

    Mail::assertSent(TransportTestMail::class, fn (TransportTestMail $mail): bool => $mail->hasTo('ops@example.com'));
    expect(Activity::query()->where('event', 'mail.test')->count())->toBe(1);
});
