<?php

declare(strict_types=1);

namespace App\Actions\Invitations;

use App\Mail\InvitationMail;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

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

        $expiresAt = $invitation->expires_at ?? now()->addDays(7);
        $url = URL::temporarySignedRoute('invitations.accept', $expiresAt, [
            'invitation' => $invitation->ulid,
            'token' => $plain,
        ]);

        session()->flash('invite_url', $url);

        Mail::to($invitation->email)->send(new InvitationMail(
            $company->name,
            $role,
            $expiresAt->toDayDateTimeString(),
            $url,
        ));

        $this->audit->log('invitation.sent', 'Sent an invitation.', $invitation, [
            'email' => $invitation->email,
            'role' => $role,
        ]);

        return $invitation;
    }
}
