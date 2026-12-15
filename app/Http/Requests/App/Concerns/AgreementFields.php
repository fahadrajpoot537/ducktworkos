<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Concerns;

use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

trait AgreementFields
{
    /**
     * @return array<string, mixed>
     */
    protected function agreementFieldRules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'customer_ulid' => ['required', 'string', 'size:26', Rule::exists('customers', 'ulid')->where('company_id', $companyId)],
            'template_ulid' => ['nullable', 'string', 'size:26', Rule::exists('agreement_templates', 'ulid')->where('company_id', $companyId)],
            'equipment' => ['required', 'array', 'min:1', 'max:100'],
            'equipment.*' => ['required', 'string', 'size:26', 'distinct', Rule::exists('equipment', 'ulid')->where('company_id', $companyId)],
            'cadence' => ['required', 'string', Rule::in(['monthly', 'quarterly', 'semi_annual', 'annual', 'custom'])],
            'interval_months' => ['required_if:cadence,custom', 'nullable', 'integer', 'min:1', 'max:60'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'price' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'billing_frequency' => ['required', 'string', Rule::in(['monthly', 'quarterly', 'annual'])],
            'included_hours' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/'],
            'materials_cap' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'exclusions' => ['nullable', 'string', 'max:5000'],
            'sla_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'auto_renew' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
