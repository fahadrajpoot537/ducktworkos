<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Technician;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderLaborRequest extends FormRequest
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
            'technician_ulid' => ['required', 'string', 'size:26', Rule::exists(Technician::class, 'ulid')->where('company_id', $companyId)->where('status', 'active')],
            'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'description' => ['nullable', 'string', 'max:500'],
            'billable' => ['required', 'boolean'],
            'client_uuid' => ['nullable', 'uuid'],
            'adjustment_ulid' => ['nullable', 'string', 'size:26', Rule::exists(WorkOrderLaborEntry::class, 'ulid')->where('company_id', $companyId)],
        ];
    }
}
