<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;

final class DismissFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment && ($this->user()?->can('dismissFlag', $equipment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'until' => ['required', 'date', 'after_or_equal:today'],
        ];
    }
}
