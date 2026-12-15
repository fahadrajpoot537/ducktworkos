<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use App\Models\WorkOrderMaterialEntry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('addEntry', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'description' => ['required', 'string', 'max:200'],
            'sku' => ['nullable', 'string', 'max:40'],
            'quantity' => ['required', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/'],
            'unit_cost_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            'unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'billable' => ['required', 'boolean'],
            'taxable' => ['required', 'boolean'],
            'client_uuid' => ['nullable', 'uuid'],
            'adjustment_ulid' => ['nullable', 'string', 'size:26', Rule::exists(WorkOrderMaterialEntry::class, 'ulid')->where('company_id', $companyId)],
        ];
    }
}
