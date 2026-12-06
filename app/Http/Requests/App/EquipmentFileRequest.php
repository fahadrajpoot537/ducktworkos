<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Equipment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EquipmentFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment && ($this->user()?->can('upload', $equipment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file'],
            'kind' => ['required', Rule::in(['photo', 'document', 'nameplate'])],
        ];
    }
}
