<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\BillingInterval;
use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('plan');

        if ($plan instanceof Plan) {
            return $this->user()?->can('update', $plan) ?? false;
        }

        return $this->user()?->can('create', Plan::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $plan = $this->route('plan');
        $planId = $plan instanceof Plan ? $plan->id : null;

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('plans', 'slug')->ignore($planId)],
            'description' => ['nullable', 'string', 'max:2000'],
            'currency' => ['required', 'string', 'size:3'],
            'price_per_seat_cents' => ['required', 'integer', 'min:0'],
            'billing_interval' => ['required', Rule::enum(BillingInterval::class)],
            'min_seats' => ['required', 'integer', 'min:1'],
            'max_seats' => ['nullable', 'integer', 'gte:min_seats'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'is_active' => ['required', 'boolean'],
            'is_public' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'features' => ['array'],
            'features.*' => ['string', 'max:80'],
        ];
    }
}
