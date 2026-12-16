<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Companies\LastAdminGuard;
use App\Actions\Companies\ProvisionCompany;
use App\Actions\Invitations\CreateInvitationAction;
use App\Actions\Team\EnsureInvitedTechnician;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreInvitationRequest;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\TechnicianProfile;
use App\Models\User;
use App\Queries\App\UserIndexQuery;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\PermissionCache;
use App\Support\Authorization\RoleRank;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

final class UserController extends Controller
{
    public function index(Request $request, UserIndexQuery $query): Response
    {
        $this->authorize('viewAny', User::class);
        $company = $this->company();

        $open = $this->invitationList(open: true);
        $revoked = $this->invitationList(open: false);

        return Inertia::render('App/Users/Index', [
            'users' => $query->paginate($request)->through(fn (User $member): array => $this->presentUser($member)),
            'invitations' => $open,
            'revoked_invitations' => $revoked,
            'roles' => Role::query()->where('company_id', $company->id)->orderBy('name')->pluck('name'),
            'filters' => ['search' => $request->string('search')->toString()],
        ]);
    }

    public function invite(StoreInvitationRequest $request, CreateInvitationAction $action): RedirectResponse
    {
        /** @var array{email: string, role: string} $data */
        $data = $request->validated();
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $action->execute($this->company(), $user, $data['email'], $data['role']);

        return back()->with('success', 'Invitation sent.');
    }

    public function update(Request $request, User $user, ProvisionCompany $provision, LastAdminGuard $guard, PermissionCache $cache, AuditLogger $audit, RoleRank $ranks): RedirectResponse
    {
        $this->authorize('update', $user);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $user->load('roles:id,name,company_id,rank');
        $data = $request->validate([
            'role' => ['required', 'string', 'max:40'],
            'status' => ['required', 'in:active,disabled'],
        ]);

        $nextStatus = $data['status'] === 'disabled' ? UserStatus::Disabled : UserStatus::Active;
        $roleChanged = $this->roleName($user) !== $data['role'];

        if ($actor->is($user) && ($roleChanged || $nextStatus === UserStatus::Disabled)) {
            throw ValidationException::withMessages([
                'role' => 'You cannot change your own role or disable yourself.',
            ]);
        }

        if (is_numeric($user->company_id) && $ranks->forName((int) $user->company_id, $data['role']) < $ranks->best($actor)) {
            throw ValidationException::withMessages([
                'role' => 'You cannot assign a role above your own.',
            ]);
        }

        $losingAdmin = $roleChanged && $user->hasRole(RoleName::Admin->value) && $data['role'] !== RoleName::Admin->value;

        if ($losingAdmin || ($user->status === UserStatus::Active && $nextStatus === UserStatus::Disabled)) {
            $guard->assertCanRemove($user);
        }

        $version = (int) $user->session_version;

        if ($user->status === UserStatus::Active && $nextStatus === UserStatus::Disabled) {
            $version++;
        }

        $user->forceFill([
            'status' => $nextStatus,
            'session_version' => $version,
        ])->save();
        $role = RoleName::tryFrom($data['role']);

        if ($role instanceof RoleName) {
            $provision->assign($user, $role);
        } else {
            setPermissionsTeamId($user->company_id);
            $user->syncRoles([$data['role']]);
        }

        if ($role === RoleName::Technician) {
            $memberCompany = $user->company()->first();

            if ($memberCompany instanceof Company) {
                app(EnsureInvitedTechnician::class)->attach($memberCompany, $user, true);
            }
        }

        if (is_numeric($user->company_id)) {
            $cache->bump((int) $user->company_id);
        }

        $audit->log('users.updated', 'Updated a user.', $user, ['role' => $data['role'], 'status' => $nextStatus->value]);

        return back()->with('success', 'User updated.');
    }

    public function technician(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('technicians.manage') ?? false, 403);
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'skills' => ['array'],
            'skills.*' => ['string', 'max:80'],
            'availability' => ['array'],
        ]);

        $profile = $user->technicianProfile()->first() ?? new TechnicianProfile;
        $profile->fill([
            'phone' => $data['phone'] ?? null,
            'skills' => $data['skills'] ?? [],
            'availability' => $data['availability'] ?? [],
        ]);
        $profile->setAttribute('user_id', $user->getKey());
        $profile->save();
        $audit->log('technicians.updated', 'Updated a technician profile.', $user);

        return back()->with('success', 'Technician profile saved.');
    }

    public function resend(Invitation $invitation, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $invitation);
        $plain = Str::random(64);
        $invitation->forceFill([
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ])->save();

        app(CreateInvitationAction::class)->deliver($invitation, $this->company(), $plain);
        $audit->log('invitation.resent', 'Sent an invitation again.', $invitation);

        return back()->with('success', 'Invitation sent.');
    }

    public function revoke(Invitation $invitation, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $invitation);
        $invitation->forceFill(['revoked_at' => now()])->save();
        $audit->log('invitation.revoked', 'Revoked an invitation.', $invitation);

        return back()->with('success', 'Invitation revoked.');
    }

    /**
     * @return Collection<int, array{ulid: string, email: string, role: string, expires_at: string|null, delivery_status: string, delivery_error: string|null}>
     */
    private function invitationList(bool $open): Collection
    {
        return Invitation::query()
            ->select(['id', 'ulid', 'company_id', 'email', 'role', 'expires_at', 'accepted_at', 'revoked_at', 'delivery_status', 'delivery_error'])
            ->whereNull('accepted_at')
            ->when($open, fn ($query) => $query->whereNull('revoked_at'))
            ->when(! $open, fn ($query) => $query->whereNotNull('revoked_at'))
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Invitation $invitation): array => [
                'ulid' => $invitation->ulid,
                'email' => $invitation->email,
                'role' => $invitation->role,
                'expires_at' => $invitation->expires_at?->toIso8601String(),
                'delivery_status' => (string) $invitation->getAttribute('delivery_status'),
                'delivery_error' => is_string($invitation->getAttribute('delivery_error')) ? $invitation->getAttribute('delivery_error') : null,
            ]);
    }

    /**
     * @return array{ulid: string, name: string, email: string, status: string, role: string|null}
     */
    private function presentUser(User $member): array
    {
        return [
            'ulid' => $member->ulid,
            'name' => $member->name,
            'email' => $member->email,
            'status' => $member->status->value,
            'role' => $this->roleName($member),
        ];
    }

    private function roleName(User $user): ?string
    {
        $role = $user->roles->first();

        if ($role === null) {
            return null;
        }

        $name = $role->getAttribute('name');

        return is_string($name) ? $name : null;
    }

    private function company(): Company
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);
        $company = $user->company()->first();
        abort_if($company === null, 404);

        return $company;
    }
}
