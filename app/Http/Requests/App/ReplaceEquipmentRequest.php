<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReplaceEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment && ($this->user()?->can('replaceUnit', $equipment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'manufacturer' => ['required', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => [
                'nullable',
                'string',
                'max:120',
                Rule::unique('equipment', 'serial_number')->where(fn ($query) => $query
                    ->where('company_id', app(TenantContext::class)->id())
                    ->where('manufacturer', trim((string) $this->input('manufacturer')))),
            ],
            'unit_tag' => ['nullable', 'string', 'max:40'],
        ];
    }
}
