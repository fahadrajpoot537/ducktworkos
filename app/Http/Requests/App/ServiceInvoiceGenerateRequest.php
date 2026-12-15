<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\ServiceInvoice;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ServiceInvoiceGenerateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceInvoice::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'work_order_ulid' => ['required', 'string', Rule::exists('work_orders', 'ulid')->where('company_id', $companyId)],
        ];
    }
}
