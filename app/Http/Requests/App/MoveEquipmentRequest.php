<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveEquipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment && ($this->user()?->can('move', $equipment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'location_ulid' => [
                'required',
                'string',
                Rule::exists('locations', 'ulid')->where(fn ($query) => $query
                    ->where('company_id', app(TenantContext::class)->id())
                    ->whereNull('deleted_at')),
            ],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
