<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Company;
use App\Models\Equipment;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;
use App\Services\SettingsResolver;

final class EquipmentPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'equipment.view');
    }

    public function view(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.view', $equipment);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'equipment.create');
    }

    public function update(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.update', $equipment);
    }

    public function correct(User $user, Equipment $equipment): bool
    {
        if (! $this->allows($user, 'equipment.view', $equipment)) {
            return false;
        }

        $company = Company::query()->find($user->company_id);

        return $company instanceof Company
            && app(SettingsResolver::class)->boolean($company, 'technician.can_edit_equipment');
    }

    public function delete(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.decommission', $equipment);
    }

    public function addHistory(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.history.add', $equipment);
    }

    public function regenerateQr(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.regenerate-qr', $equipment);
    }

    public function decommission(User $user, Equipment $equipment): bool
    {
        return $this->delete($user, $equipment);
    }

    public function reactivate(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.update', $equipment);
    }

    public function move(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.move', $equipment);
    }

    public function replaceUnit(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.replace', $equipment);
    }

    public function dismissFlag(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.dismiss-flag', $equipment);
    }

    public function upload(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.files.upload', $equipment);
    }

    public function viewFiles(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.files.view', $equipment);
    }

    public function deleteFile(User $user, Equipment $equipment): bool
    {
        return $this->allows($user, 'equipment.files.delete', $equipment);
    }
}
