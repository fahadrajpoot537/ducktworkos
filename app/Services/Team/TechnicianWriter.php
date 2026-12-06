<?php

declare(strict_types=1);

namespace App\Services\Team;

use App\Enums\TechnicianStatus;
use App\Models\Company;
use App\Models\Skill;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\TechnicianAvailabilityRule;
use App\Models\TechnicianTimeOff;
use App\Models\User;
use App\Services\Billing\SeatCalculator;
use App\Services\Billing\SeatEnforcer;
use App\Services\Billing\StartCompanyTrial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TechnicianWriter
{
    public function __construct(
        private readonly SeatEnforcer $seats,
        private readonly SeatCalculator $calculator,
        private readonly TechnicianAvailabilityService $availability,
        private readonly StartCompanyTrial $trials,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $skills
     */
    public function create(Company $company, array $data, array $skills, bool $active): Technician
    {
        return DB::transaction(function () use ($company, $data, $skills, $active): Technician {
            $subscription = $this->lockSubscription($company);

            if ($active) {
                $this->seats->assertCanActivate($subscription, $this->seats->lockedActiveCount());
            }

            $technician = new Technician([
                'user_id' => $data['user_id'] ?? null,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'employee_code' => $data['employee_code'] ?? null,
                'status' => $active ? TechnicianStatus::Active : TechnicianStatus::Inactive,
                'hired_at' => $data['hired_at'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $technician->company_id = $company->id;
            $technician->save();
            $this->syncSkills($company, $technician, $skills);
            $this->seats->snapshot($subscription, $this->calculator->countFromDatabase($company->id), 'change');
            $this->calculator->forget($company);

            return $technician;
        });
    }

    public function activate(Company $company, Technician $technician): void
    {
        if ($technician->status === TechnicianStatus::Active) {
            return;
        }

        DB::transaction(function () use ($company, $technician): void {
            $subscription = $this->lockSubscription($company);
            $this->seats->assertCanActivate($subscription, $this->seats->lockedActiveCount());
            $technician->forceFill([
                'status' => TechnicianStatus::Active,
                'deactivated_at' => null,
                'deactivation_reason' => null,
            ])->save();
            $this->seats->snapshot($subscription, $this->calculator->countFromDatabase($company->id), 'change');
            $this->calculator->forget($company);
        });
    }

    public function deactivate(Company $company, Technician $technician, string $reason): void
    {
        DB::transaction(function () use ($company, $technician, $reason): void {
            $subscription = Subscription::query()->lockForUpdate()->first();
            $technician->forceFill([
                'status' => TechnicianStatus::Inactive,
                'deactivated_at' => now(),
                'deactivation_reason' => $reason,
            ])->save();

            if ($subscription instanceof Subscription) {
                $this->seats->snapshot($subscription, $this->calculator->countFromDatabase($company->id), 'change');
            }

            $this->calculator->forget($company);
        });
    }

    /**
     * @param  list<array{weekday: int, start_time: string, end_time: string, effective_from: string|null, effective_to: string|null}>  $rules
     */
    public function replaceAvailability(Technician $technician, string $timezone, array $rules): void
    {
        foreach ($rules as $index => $rule) {
            if ($rule['start_time'] >= $rule['end_time']) {
                throw ValidationException::withMessages([
                    "rules.$index.start_time" => 'The end time must be after the start time.',
                ]);
            }

            foreach ($rules as $otherIndex => $other) {
                if ($otherIndex <= $index || $rule['weekday'] !== $other['weekday']) {
                    continue;
                }

                if (
                    $this->availability->timesOverlap($rule['start_time'], $rule['end_time'], $other['start_time'], $other['end_time'])
                    && $this->availability->datesOverlap($rule['effective_from'], $rule['effective_to'], $other['effective_from'], $other['effective_to'])
                ) {
                    throw ValidationException::withMessages([
                        "rules.$index.weekday" => 'Availability rules cannot overlap.',
                    ]);
                }
            }
        }

        DB::transaction(function () use ($technician, $timezone, $rules): void {
            $technician->availabilityRules()->delete();

            foreach ($rules as $rule) {
                $row = new TechnicianAvailabilityRule([
                    'technician_id' => $technician->id,
                    'weekday' => $rule['weekday'],
                    'start_time' => $rule['start_time'],
                    'end_time' => $rule['end_time'],
                    'timezone' => $timezone,
                    'effective_from' => $rule['effective_from'],
                    'effective_to' => $rule['effective_to'],
                ]);
                $row->company_id = $technician->company_id;
                $row->save();
            }
        });
    }

    public function addTimeOff(Technician $technician, CarbonImmutable $starts, CarbonImmutable $ends, string $type, ?string $note): void
    {
        if ($ends->lessThanOrEqualTo($starts) || $this->availability->timeOffOverlaps($technician, $starts, $ends)) {
            throw ValidationException::withMessages([
                'starts_at' => 'Time off cannot overlap existing time off.',
            ]);
        }

        $row = new TechnicianTimeOff([
            'technician_id' => $technician->id,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'type' => $type,
            'note' => $note,
        ]);
        $row->company_id = $technician->company_id;
        $row->save();
    }

    /**
     * @param  list<array<string, mixed>>  $skills
     */
    public function syncSkills(Company $company, Technician $technician, array $skills): void
    {
        $technician->skills()->detach();

        foreach ($skills as $skill) {
            $ulid = $skill['skill'] ?? null;

            if (! is_string($ulid)) {
                continue;
            }

            $model = Skill::query()->where('ulid', $ulid)->first();

            if (! $model instanceof Skill) {
                throw ValidationException::withMessages([
                    'skills' => 'Choose a skill from this company.',
                ]);
            }

            $technician->skills()->attach($model->id, [
                'company_id' => $company->id,
                'proficiency' => (int) ($skill['proficiency'] ?? 1),
                'certification_number' => $skill['certification_number'] ?? null,
                'certified_at' => $skill['certified_at'] ?? null,
                'expires_at' => $skill['expires_at'] ?? null,
            ]);
        }
    }

    public function assertBillableUser(User $user): void
    {
        if ($user->company_id !== null) {
            setPermissionsTeamId($user->company_id);
        }

        $user->load('roles');
        $billable = false;

        foreach ($user->roles as $role) {
            if ((bool) $role->getAttribute('is_billable') === true) {
                $billable = true;
            }
        }

        if (! $billable) {
            throw ValidationException::withMessages([
                'user_ulid' => 'The linked login must have a billable technician role.',
            ]);
        }
    }

    private function lockSubscription(Company $company): Subscription
    {
        $subscription = Subscription::query()->lockForUpdate()->orderByDesc('id')->first();

        if ($subscription instanceof Subscription) {
            return $subscription;
        }

        $started = $this->trials->start($company);

        if (! $started instanceof Subscription) {
            throw ValidationException::withMessages([
                'status' => 'This workspace has no subscription.',
            ]);
        }

        $locked = Subscription::query()->whereKey($started->getKey())->lockForUpdate()->first();

        if (! $locked instanceof Subscription) {
            throw ValidationException::withMessages([
                'status' => 'This workspace has no subscription.',
            ]);
        }

        return $locked;
    }
}
