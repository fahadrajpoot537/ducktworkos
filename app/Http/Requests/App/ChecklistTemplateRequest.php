<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ChecklistTemplate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChecklistTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('checklistTemplate');

        if ($template instanceof ChecklistTemplate) {
            return $this->user()?->can('update', $template) ?? false;
        }

        return $this->user()?->can('create', ChecklistTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $template = $this->route('checklistTemplate');
        $companyId = app(TenantContext::class)->id();

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('checklist_templates', 'slug')
                    ->where(fn ($query) => $query->where('company_id', $companyId))
                    ->ignore($template instanceof ChecklistTemplate ? $template->id : null),
            ],
            'work_order_type_ulid' => [
                'nullable',
                'string',
                Rule::exists('work_order_types', 'ulid')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'equipment_type_ulid' => [
                'nullable',
                'string',
                Rule::exists('equipment_types', 'ulid')->where(fn ($query) => $query->where('company_id', $companyId)),
            ],
            'is_active' => ['boolean'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.label' => ['required', 'string', 'max:160'],
            'items.*.item_type' => ['required', Rule::in(['check', 'number', 'text', 'photo_required', 'signature_required'])],
            'items.*.is_required' => ['boolean'],
            'items.*.sort' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
