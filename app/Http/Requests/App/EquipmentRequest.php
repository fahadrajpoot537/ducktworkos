<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Support\Tenancy\TenantContext;
use Closure;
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
        $companyId = app(TenantContext::class)->id();

        return [
            'manufacturer' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'unit_tag' => ['nullable', 'string', 'max:40'],
            'serial_number' => [
                'nullable',
                'string',
                'max:120',
                Rule::unique('equipment', 'serial_number')
                    ->where(fn ($query) => $query
                        ->where('company_id', $companyId)
                        ->where('manufacturer', trim((string) $this->input('manufacturer'))))
                    ->ignore($this->route('equipment') instanceof Equipment ? $this->route('equipment') : null),
            ],
            'tonnage' => ['nullable', 'numeric', 'min:0.5', 'max:1000', $this->halfTon()],
            'equipment_type_ulid' => [
                'nullable',
                'string',
                Rule::exists('equipment_types', 'ulid')->where(
                    fn ($query) => $query->where('company_id', $companyId)->whereNull('deleted_at'),
                ),
            ],
            'refrigerant_type_ulid' => [
                'nullable',
                'string',
                Rule::exists('refrigerant_types', 'ulid')->where(
                    fn ($query) => $query->where('company_id', $companyId)->whereNull('deleted_at'),
                ),
            ],
            'refrigerant_type' => ['nullable', 'string', 'max:40'],
            'install_date' => ['nullable', 'date', 'before_or_equal:today'],
            'warranty_expiry' => ['nullable', 'date', 'after_or_equal:install_date'],
            'warranty_parts_expires_on' => ['nullable', 'date'],
            'warranty_labor_expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(EquipmentStatus::class)],
        ];
    }

    private function halfTon(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_numeric($value)) {
                return;
            }

            $tenths = (int) round(((float) $value) * 10);

            if ($tenths % 5 !== 0) {
                $fail('Tonnage must be in steps of 0.5.');
            }
        };
    }
}
