<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubscriptionActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->is_super_admin;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'reason' => ['required', 'string', 'max:500'],
            'plan_ulid' => ['sometimes', 'string', 'size:26'],
            'status' => ['sometimes', Rule::enum(SubscriptionStatus::class)],
            'days' => ['sometimes', 'integer', 'min:1', 'max:90'],
            'seat_limit' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'trial_ends_at' => ['sometimes', 'nullable', 'date'],
        ];

        if ($this->routeIs('admin.subscriptions.status')) {
            $current = $this->currentStatus();
            $allowed = $current instanceof SubscriptionStatus
                ? array_map(fn (SubscriptionStatus $status): string => $status->value, app(SubscriptionStateMachine::class)->allowed($current))
                : [];
            $rules['status'] = ['required', Rule::in($allowed)];

            if ($this->input('status') === SubscriptionStatus::Trialing->value && $current === SubscriptionStatus::Suspended) {
                $rules['trial_ends_at'] = ['required', 'date', 'after:now'];
            }
        }

        if ($this->routeIs('admin.subscriptions.reactivate')) {
            $rules['status'] = ['required', Rule::in([
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])];
            $rules['trial_ends_at'] = ['exclude_unless:status,trialing', 'required', 'date', 'after:now'];
        }

        return $rules;
    }

    private function currentStatus(): ?SubscriptionStatus
    {
        $ulid = $this->route('company');

        if (! is_string($ulid)) {
            return null;
        }

        $companyId = Company::query()->where('ulid', $ulid)->value('id');

        if (! is_numeric($companyId)) {
            return null;
        }

        $status = Subscription::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', (int) $companyId)
            ->latest('id')
            ->value('status');

        if ($status instanceof SubscriptionStatus) {
            return $status;
        }

        return is_string($status) ? SubscriptionStatus::tryFrom($status) : null;
    }
}
