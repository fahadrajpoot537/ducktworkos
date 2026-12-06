<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        if ($equipment instanceof Equipment) {
            return $this->user()?->can('update', $equipment) ?? false;
        }

        return $this->user()?->can('create', Equipment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'manufacturer' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => [
                'nullable',
                'string',
                'max:120',
                Rule::unique('equipment', 'serial_number')
                    ->where(fn ($query) => $query
                        ->where('company_id', app(TenantContext::class)->id())
                        ->where('manufacturer', trim((string) $this->input('manufacturer'))))
                    ->ignore($this->route('equipment') instanceof Equipment ? $this->route('equipment') : null),
            ],
            'tonnage' => ['nullable', 'numeric', 'min:0.5', 'max:1000'],
            'refrigerant_type' => ['nullable', 'string', 'max:40'],
            'install_date' => ['nullable', 'date', 'before_or_equal:today'],
            'warranty_expiry' => ['nullable', 'date', 'after_or_equal:install_date'],
            'status' => ['required', Rule::enum(EquipmentStatus::class)],
        ];
    }
}
