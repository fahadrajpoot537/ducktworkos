<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Companies\ProvisionCompany;
use App\Actions\Invitations\CreateInvitationAction;
use App\Actions\Team\EnsureInvitedTechnician;
use App\Enums\RoleName;
use App\Enums\TimeOffType;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\TechnicianRequest;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\Skill;
use App\Models\Technician;
use App\Models\TechnicianAvailabilityRule;
use App\Models\TechnicianSkill;
use App\Models\TechnicianTimeOff;
use App\Models\User;
use App\Queries\App\TechnicianIndexQuery;
use App\Services\Team\TechnicianWriter;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class TechnicianController extends Controller
{
    public function index(Request $request, TechnicianIndexQuery $query): Response
    {
        $this->authorize('viewAny', Technician::class);
        app(EnsureInvitedTechnician::class)->syncCurrent();

        return Inertia::render('App/Technicians/Index', [
            'technicians' => $query->paginate($request)->through(fn (Technician $technician): array => [
                'ulid' => $technician->ulid,
                'name' => $technician->displayName(),
                'email' => $technician->email,
                'phone' => $technician->phone,
                'employee_code' => $technician->employee_code,
                'status' => $technician->status->value,
                'user_ulid' => $technician->user?->ulid,
            ]),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
            ],
            'logins' => User::query()
                ->select(['id', 'ulid', 'name', 'email'])
                ->where('status', UserStatus::Active)
                ->whereHas('roles', fn ($query) => $query->where('is_billable', true))
                ->orderBy('name')
                ->limit(100)
                ->get()
                ->map(fn (User $login): array => [
                    'ulid' => $login->ulid,
                    'name' => $login->name,
                    'email' => $login->email,
                ]),
        ]);
    }

    public function store(TechnicianRequest $request, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $data['employee_code'] = $this->blankToNull($data['employee_code'] ?? null);
        $data['user_id'] = $this->linkedUserId($request, $writer);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $inviteEmail = $this->claimExistingLogin($company, $data);
        $this->requirePassword($inviteEmail, $data);
        $active = (bool) $data['active'];
        /** @var list<array<string, mixed>> $skills */
        $skills = $data['skills'] ?? [];
        $technician = $writer->create($company, $data, $skills, $active);
        $audit->log($active ? 'technicians.activated' : 'technicians.created', 'Saved a technician.', $technician);

        $signedIn = false;

        if ($inviteEmail !== null) {
            $signedIn = $this->openLogin($company, $actor, $technician, $inviteEmail, $data);
        }

        return to_route('app.technicians.show', $technician)->with(
            'success',
            $signedIn ? 'Technician saved. They can sign in now with '.$inviteEmail.'.' : 'Technician saved.',
        );
    }

    public function show(Technician $technician): Response
    {
        $this->authorize('view', $technician);
        $technician->load([
            'skills:id,ulid,name',
            'user:id,ulid,name',
        ]);
        $assignments = TechnicianSkill::query()
            ->where('technician_id', $technician->id)
            ->get()
            ->keyBy('skill_id');

        return Inertia::render('App/Technicians/Show', [
            'technician' => [
                'ulid' => $technician->ulid,
                'first_name' => $technician->first_name,
                'last_name' => $technician->last_name,
                'email' => $technician->email,
                'phone' => $technician->phone,
                'employee_code' => $technician->employee_code,
                'status' => $technician->status->value,
                'hired_at' => $technician->hired_at?->toDateString(),
                'notes' => $technician->notes,
                'user_ulid' => $technician->user?->ulid,
                'skills' => $technician->skills->map(function (Skill $skill) use ($assignments): array {
                    $link = $assignments->get($skill->id);

                    return [
                        'skill' => $skill->ulid,
                        'name' => $skill->name,
                        'proficiency' => $link instanceof TechnicianSkill ? $link->proficiency : 1,
                        'certification_number' => $link instanceof TechnicianSkill ? $link->certification_number : null,
                        'certified_at' => $link instanceof TechnicianSkill ? $link->certified_at?->toDateString() : null,
                        'expires_at' => $link instanceof TechnicianSkill ? $link->expires_at?->toDateString() : null,
                    ];
                })->all(),
            ],
            'catalog' => Skill::query()->select(['ulid', 'name', 'category', 'is_active'])->where('is_active', true)->orderBy('name')->get()->map(fn (Skill $skill): array => [
                'ulid' => $skill->ulid,
                'name' => $skill->name,
                'category' => $skill->category,
            ]),
            'availability' => Inertia::defer(fn () => $technician->availabilityRules()->get()->map(fn (TechnicianAvailabilityRule $rule): array => [
                'ulid' => $rule->ulid,
                'weekday' => $rule->weekday,
                'start_time' => substr((string) $rule->start_time, 0, 5),
                'end_time' => substr((string) $rule->end_time, 0, 5),
                'effective_from' => $rule->effective_from?->toDateString(),
                'effective_to' => $rule->effective_to?->toDateString(),
            ])),
            'timeOff' => Inertia::defer(fn () => $technician->timeOff()->latest('starts_at')->limit(50)->get()->map(fn (TechnicianTimeOff $off): array => [
                'ulid' => $off->ulid,
                'starts_at' => $off->starts_at->toIso8601String(),
                'ends_at' => $off->ends_at->toIso8601String(),
                'type' => $off->type->value,
                'note' => $off->note,
            ])),
        ]);
    }

    public function update(TechnicianRequest $request, Technician $technician, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        /** @var array<string, mixed> $data */
        $data = $request->validated();
        $wasActive = $technician->status->value === 'active';
        $active = (bool) $data['active'];

        if ($active && ! $wasActive) {
            $writer->activate($company, $technician);
        }

        if (! $active && $wasActive) {
            $writer->deactivate($company, $technician, 'Updated from the technician form.');
        }

        $data['user_id'] = $this->linkedUserId($request, $writer);
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $previousEmail = Str::lower(trim((string) $technician->email));
        $inviteEmail = $technician->user_id === null ? $this->claimExistingLogin($company, $data) : null;

        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        if ($inviteEmail === $previousEmail && $password === '') {
            $inviteEmail = null;
        }

        $this->requirePassword($inviteEmail, $data);
        $technician->fill([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'employee_code' => $this->blankToNull($data['employee_code'] ?? null),
            'hired_at' => $data['hired_at'] ?? null,
            'notes' => $data['notes'] ?? null,
            'user_id' => $data['user_id'],
        ])->save();
        /** @var list<array<string, mixed>> $skills */
        $skills = $data['skills'] ?? [];
        $writer->syncSkills($company, $technician, $skills);
        $audit->log('technicians.updated', 'Updated a technician.', $technician);

        $signedIn = false;

        if ($inviteEmail !== null) {
            $signedIn = $this->openLogin($company, $actor, $technician, $inviteEmail, $data);
        }

        return back()->with(
            'success',
            $signedIn ? 'Technician updated. They can sign in now with '.$inviteEmail.'.' : 'Technician updated.',
        );
    }

    public function activate(Technician $technician, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('deactivate', $technician);
        $writer->activate($this->company(), $technician);
        $audit->log('technicians.activated', 'Activated a technician.', $technician);

        return back()->with('success', 'Technician activated.');
    }

    public function deactivate(Request $request, Technician $technician, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('deactivate', $technician);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $writer->deactivate($this->company(), $technician, $data['reason']);
        $audit->log('technicians.deactivated', 'Deactivated a technician.', $technician, ['reason' => $data['reason']]);

        return back()->with('success', 'Technician deactivated.');
    }

    public function availability(Request $request, Technician $technician, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $technician);
        $data = $request->validate([
            'rules' => ['array'],
            'rules.*.weekday' => ['required', 'integer', 'between:1,7'],
            'rules.*.start_time' => ['required', 'date_format:H:i'],
            'rules.*.end_time' => ['required', 'date_format:H:i'],
            'rules.*.effective_from' => ['nullable', 'date'],
            'rules.*.effective_to' => ['nullable', 'date'],
        ]);
        /** @var list<array{weekday: int, start_time: string, end_time: string, effective_from: string|null, effective_to: string|null}> $rules */
        $rules = $data['rules'] ?? [];
        $writer->replaceAvailability($technician, $this->company()->timezone, $rules);
        $audit->log('technicians.availability', 'Updated technician availability.', $technician);

        return back()->with('success', 'Availability saved.');
    }

    public function timeOff(Request $request, Technician $technician, TechnicianWriter $writer, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $technician);
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'type' => ['required', 'in:'.implode(',', TimeOffType::values())],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $writer->addTimeOff(
            $technician,
            CarbonImmutable::parse($data['starts_at'])->utc(),
            CarbonImmutable::parse($data['ends_at'])->utc(),
            $data['type'],
            $data['note'] ?? null,
        );
        $audit->log('technicians.time_off', 'Added technician time off.', $technician);

        return back()->with('success', 'Time off added.');
    }

    public function removeTimeOff(Technician $technician, TechnicianTimeOff $timeOff, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $technician);
        abort_unless((int) $timeOff->technician_id === (int) $technician->id, 404);
        $timeOff->delete();
        $audit->log('technicians.time_off_removed', 'Removed technician time off.', $technician);

        return back()->with('success', 'Time off removed.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function claimExistingLogin(Company $company, array &$data): ?string
    {
        if ($data['user_id'] !== null) {
            return null;
        }

        $email = is_string($data['email'] ?? null) ? Str::lower(trim($data['email'])) : '';

        if ($email === '') {
            return null;
        }

        $existing = User::withoutGlobalScope(CompanyScope::class)->where('email', $email)->first();

        if (! $existing instanceof User) {
            return $email;
        }

        if ((int) $existing->company_id !== (int) $company->id) {
            throw ValidationException::withMessages([
                'email' => 'That email already belongs to another company.',
            ]);
        }

        $data['user_id'] = (int) $existing->getKey();

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * @param  array<string, mixed>  $data
     */
    private function requirePassword(?string $email, array $data): void
    {
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        if ($email !== null && $password === '') {
            throw ValidationException::withMessages([
                'password' => 'Set a password so this technician can sign in.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function openLogin(Company $company, User $actor, Technician $technician, string $email, array $data): bool
    {
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';

        $name = trim((string) $data['first_name'].' '.(string) $data['last_name']);
        $user = User::query()->create([
            'name' => $name !== '' ? $name : $email,
            'email' => $email,
            'password' => $password,
            'status' => UserStatus::Active,
            'locale' => 'en',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        app(ProvisionCompany::class)->assign($user, RoleName::Technician);
        $technician->forceFill(['user_id' => $user->id])->save();

        try {
            app(CreateInvitationAction::class)->execute($company, $actor, $email, 'technician');
        } catch (ValidationException) {
            return true;
        }

        return true;
    }

    private function linkedUserId(TechnicianRequest $request, TechnicianWriter $writer): ?int
    {
        $ulid = $request->string('user_ulid')->toString();

        if ($ulid === '') {
            return null;
        }

        $linked = User::query()->where('ulid', $ulid)->first();
        $actor = $request->user();

        if (! $linked instanceof User || ! $actor instanceof User || (int) $linked->company_id !== (int) $actor->company_id) {
            throw ValidationException::withMessages([
                'user_ulid' => 'Choose a login from this company.',
            ]);
        }

        $writer->assertBillableUser($linked);

        return (int) $linked->getKey();
    }

    private function blankToNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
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
