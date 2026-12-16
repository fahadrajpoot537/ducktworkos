<?php

declare(strict_types=1);

namespace App\Actions\Team;

use App\Enums\RoleName;
use App\Enums\TechnicianStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Technician;
use App\Models\User;
use App\Services\Team\TechnicianWriter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EnsureInvitedTechnician
{
    public function __construct(private readonly TechnicianWriter $writer) {}

    public function syncCurrent(): void
    {
        $companyId = app(TenantContext::class)->id();

        if (! is_int($companyId)) {
            return;
        }

        $company = Company::query()->find($companyId);

        if (! $company instanceof Company) {
            return;
        }

        $warning = $this->sync($company);

        if (is_string($warning) && session()->isStarted()) {
            session()->now('error', $warning);
        }
    }

    public function sync(Company $company): ?string
    {
        setPermissionsTeamId($company->id);

        $users = User::query()
            ->where('status', UserStatus::Active)
            ->whereHas('roles', fn ($query) => $query->where('name', RoleName::Technician->value))
            ->get();

        foreach ($users as $user) {
            try {
                $this->attach($company, $user, true);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();

                return is_string($message) ? $message : 'Seat limit reached. Upgrade the plan to add another technician.';
            }
        }

        return null;
    }

    public function attach(Company $company, User $user, bool $create): void
    {
        $existing = Technician::query()->where('user_id', $user->id)->first();

        if ($existing instanceof Technician) {
            return;
        }

        $email = Str::lower($user->email);
        $match = Technician::query()
            ->whereNull('user_id')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->orderBy('id')
            ->first();

        if ($match instanceof Technician) {
            $match->forceFill(['user_id' => $user->id])->save();

            if ($create && $match->status !== TechnicianStatus::Active) {
                $this->writer->activate($company, $match);
            }

            return;
        }

        if (! $create) {
            return;
        }

        [$first, $last] = $this->names($user->name);
        $this->writer->create($company, [
            'user_id' => $user->id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
        ], [], true);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function names(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = array_shift($parts);

        return [
            is_string($first) && $first !== '' ? $first : 'Technician',
            trim(implode(' ', $parts)),
        ];
    }
}
