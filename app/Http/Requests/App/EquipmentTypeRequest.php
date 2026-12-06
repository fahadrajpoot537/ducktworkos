<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\EquipmentType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EquipmentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $type = $this->route('equipmentType');

        if ($type instanceof EquipmentType) {
            return $this->user()?->can('update', $type) ?? false;
        }

        return $this->user()?->can('create', EquipmentType::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->route('equipmentType');

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:80',
                Rule::unique('equipment_types', 'slug')
                    ->where(fn ($query) => $query->where('company_id', app(TenantContext::class)->id()))
                    ->ignore($type instanceof EquipmentType ? $type->id : null),
            ],
            'default_life_years' => ['nullable', 'integer', 'min:1', 'max:100'],
            'failure_threshold_count' => ['required', 'integer', 'min:1', 'max:50'],
            'failure_window_months' => ['required', 'integer', 'min:1', 'max:120'],
            'is_active' => ['boolean'],
        ];
    }
}
