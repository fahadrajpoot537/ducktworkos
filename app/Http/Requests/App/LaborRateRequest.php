<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\LaborRate;
use Illuminate\Foundation\Http\FormRequest;

final class LaborRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rate = $this->route('laborRate');

        if ($rate instanceof LaborRate) {
            return $this->user()?->can('update', $rate) ?? false;
        }

        return $this->user()?->can('create', LaborRate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'hourly_rate_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
