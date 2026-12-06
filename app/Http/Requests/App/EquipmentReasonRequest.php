<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;

final class EquipmentReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        if (! $equipment instanceof Equipment) {
            return false;
        }

        $ability = $this->routeIs('app.equipment.reactivate') ? 'reactivate' : 'decommission';

        return $this->user()?->can($ability, $equipment) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
