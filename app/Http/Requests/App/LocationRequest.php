<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Location;
use Illuminate\Foundation\Http\FormRequest;

final class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $location = $this->route('location');

        if ($location instanceof Location) {
            return $this->user()?->can('update', $location) ?? false;
        }

        return $this->user()?->can('create', Location::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:160'],
            'address_line_1' => ['nullable', 'string', 'max:160'],
            'address_line_2' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'size:2'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'access_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
