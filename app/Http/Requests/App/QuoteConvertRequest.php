<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Quote;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QuoteConvertRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quote = $this->route('quote');

        return $quote instanceof Quote && ($this->user()?->can('convert', $quote) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'type_ulid' => ['required', 'string', Rule::exists('work_order_types', 'ulid')->where('company_id', $companyId)],
            'priority_ulid' => ['required', 'string', Rule::exists('work_order_priorities', 'ulid')->where('company_id', $companyId)],
            'location_ulid' => ['nullable', 'string', Rule::exists('locations', 'ulid')->where('company_id', $companyId)],
        ];
    }
}
