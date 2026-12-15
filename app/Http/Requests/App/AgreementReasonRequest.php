<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ServiceAgreement;
use Illuminate\Foundation\Http\FormRequest;

final class AgreementReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $agreement = $this->route('agreement');

        if (! $agreement instanceof ServiceAgreement) {
            return false;
        }

        $ability = $this->routeIs('app.agreements.renew') ? 'renew' : 'cancel';

        return $this->user()?->can($ability, $agreement) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->routeIs('app.agreements.renew')) {
            return [];
        }

        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
