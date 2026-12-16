<?php

declare(strict_types=1);

namespace App\Actions\Invitations;

use App\Mail\InvitationMail;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use DateTimeInterface;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Throwable;

final class CreateInvitationAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(Company $company, User $inviter, string $email, string $role): Invitation
    {
        $exists = Role::query()
            ->where('company_id', $company->id)
            ->where('name', $role)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'role' => 'Choose a role that belongs to this company.',
            ]);
        }

        $plain = Str::random(64);
        $invitation = new Invitation([
            'email' => Str::lower($email),
            'role' => $role,
            'expires_at' => now()->addDays(7),
        ]);
        $invitation->token_hash = hash('sha256', $plain);
        $invitation->setAttribute('invited_by', $inviter->getKey());
        $invitation->save();

        $this->deliver($invitation, $company, $plain);
        $this->audit->log('invitation.sent', 'Sent an invitation.', $invitation, [
            'email' => $invitation->email,
            'role' => $role,
        ]);

        return $invitation;
    }

    public function deliver(Invitation $invitation, Company $company, string $plain): void
    {
        $expiresAt = $invitation->expires_at ?? now()->addDays(7);
        $url = $this->acceptUrl($invitation->ulid, $plain, $expiresAt);
        session()->flash('invite_url', $url);
        $invitation->forceFill([
            'delivery_status' => 'queued',
            'delivery_error' => null,
        ])->save();

        $mail = new InvitationMail(
            $company->name,
            $invitation->role,
            $expiresAt->toDayDateTimeString(),
            $url,
        );
        $mail->deliveryKey = 'invitation:'.$invitation->ulid;

        try {
            Mail::to($invitation->email)->sendNow($mail);
            $invitation->forceFill([
                'delivery_status' => 'sent',
                'delivery_error' => null,
            ])->save();
        } catch (Throwable) {
            $invitation->forceFill([
                'delivery_status' => 'failed',
                'delivery_error' => 'Email could not be sent. Resend.',
            ])->save();

            throw ValidationException::withMessages([
                'email' => 'Email could not be sent. Use the invitation link on this page, or resend after mail is working.',
            ]);
        }
    }

    private function acceptUrl(string $ulid, string $plain, DateTimeInterface $expiresAt): string
    {
        $previous = config('app.url');
        $root = request()->getSchemeAndHttpHost();

        if ($root !== '') {
            URL::forceRootUrl($root);
        }

        try {
            return URL::temporarySignedRoute('invitations.accept', $expiresAt, [
                'invitation' => $ulid,
                'token' => $plain,
            ]);
        } finally {
            if (is_string($previous) && $previous !== '') {
                URL::forceRootUrl($previous);
            }
        }
    }
}
