<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\AgreementFields;
use App\Models\ServiceAgreement;
use Illuminate\Foundation\Http\FormRequest;

final class StoreAgreementRequest extends FormRequest
{
    use AgreementFields;

    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceAgreement::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->agreementFieldRules();
    }
}
