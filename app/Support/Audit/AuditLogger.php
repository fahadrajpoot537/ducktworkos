<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\Activity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(string $event, string $description, ?Model $subject = null, array $properties = []): void
    {
        $companyId = app(TenantContext::class)->id();
        $logger = activity()->event($event)->withProperties($properties);

        $user = Auth::user();

        if ($user !== null) {
            $logger->causedBy($user);
        }

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        $logger->tap(function (Activity $record) use ($companyId, $subject): void {
            $record->company_id = $companyId ?? $this->subjectCompanyId($subject);
        })->log($description);
    }

    private function subjectCompanyId(?Model $subject): ?int
    {
        if (! $subject instanceof Model) {
            return null;
        }

        $attributes = $subject->getAttributes();

        if (! array_key_exists('company_id', $attributes) || ! is_numeric($attributes['company_id'])) {
            return null;
        }

        return (int) $attributes['company_id'];
    }
}
