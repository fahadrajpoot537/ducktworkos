<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\AgreementTemplate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AgreementTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        if ($template instanceof AgreementTemplate) {
            return $this->user()?->can('update', $template) ?? false;
        }

        return $this->user()?->can('create', AgreementTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:120'],
            'cadence' => ['required', 'string', Rule::in(['monthly', 'quarterly', 'semi_annual', 'annual', 'custom'])],
            'interval_months' => ['required', 'integer', 'min:1', 'max:60'],
            'visits_per_year' => ['required', 'integer', 'min:1', 'max:365'],
            'included_hours' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/'],
            'materials_cap' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'price' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'sla_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'exclusions' => ['nullable', 'string', 'max:5000'],
            'checklist_ulid' => ['nullable', 'string', 'size:26', Rule::exists('checklist_templates', 'ulid')->where('company_id', $companyId)],
            'equipment_type_ulid' => ['nullable', 'string', 'size:26', Rule::exists('equipment_types', 'ulid')->where('company_id', $companyId)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
