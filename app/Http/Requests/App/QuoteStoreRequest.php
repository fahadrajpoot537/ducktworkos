<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Quote;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QuoteStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Quote::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'mode' => ['required', 'string', Rule::in(['standalone', 'job', 'replacement'])],
            'work_order_ulid' => ['required_unless:mode,standalone', 'nullable', 'string', Rule::exists('work_orders', 'ulid')->where('company_id', $companyId)],
            'customer_ulid' => ['required_if:mode,standalone', 'nullable', 'string', Rule::exists('customers', 'ulid')->where('company_id', $companyId)],
            'location_ulid' => ['nullable', 'string', Rule::exists('locations', 'ulid')->where('company_id', $companyId)],
            'valid_until' => ['nullable', 'date'],
            'lines' => ['required_if:mode,standalone', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:255'],
            'lines.*.quantity' => ['required_with:lines', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/'],
            'lines.*.unit_price_cents' => ['required_with:lines', 'integer', 'min:0', 'max:100000000'],
            'unit_price_cents' => ['exclude_unless:mode,replacement', 'nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
