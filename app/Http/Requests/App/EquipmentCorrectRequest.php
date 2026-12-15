<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EquipmentCorrectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment && ($this->user()?->can('correct', $equipment) ?? false);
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
            'tonnage' => ['nullable', 'numeric', 'min:0.5', 'max:1000', $this->halfTon()],
            'notes' => ['nullable', 'string', 'max:5000'],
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
