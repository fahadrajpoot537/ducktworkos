<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Quote;
use Illuminate\Foundation\Http\FormRequest;

final class QuoteSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quote = $this->route('quote');

        return $quote instanceof Quote && ($this->user()?->can('send', $quote) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
        ];
    }
}
