<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Operations\AgreementHealth;
use Illuminate\Database\Eloquent\Model;

final class BustAgreementHealth
{
    public function saved(Model $model): void
    {
        $this->forget($model);
    }

    public function deleted(Model $model): void
    {
        $this->forget($model);
    }

    private function forget(Model $model): void
    {
        $companyId = $model->getAttribute('company_id');

        if (is_numeric($companyId)) {
            app(AgreementHealth::class)->forget((int) $companyId);
        }
    }
}
