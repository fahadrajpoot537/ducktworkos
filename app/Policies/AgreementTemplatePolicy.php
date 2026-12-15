<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AgreementTemplate;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class AgreementTemplatePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'agreement-templates.manage');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'agreement-templates.manage');
    }

    public function update(User $user, AgreementTemplate $template): bool
    {
        return $this->allows($user, 'agreement-templates.manage', $template);
    }
}
