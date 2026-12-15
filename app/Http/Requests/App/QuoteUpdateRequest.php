<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Quote;
use Illuminate\Foundation\Http\FormRequest;

final class QuoteUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quote = $this->route('quote');

        return $quote instanceof Quote && ($this->user()?->can('update', $quote) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'valid_until' => ['nullable', 'date'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/'],
            'lines.*.unit_price_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
