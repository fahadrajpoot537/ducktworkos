<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\AgreementVisit;
use Illuminate\Foundation\Http\FormRequest;

final class AgreementSkipRequest extends FormRequest
{
    public function authorize(): bool
    {
        $visit = $this->route('visit');

        return $visit instanceof AgreementVisit && ($this->user()?->can('skip', $visit) ?? false);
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
