<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('update', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'customer_ulid' => ['required', 'string', 'size:26', Rule::exists(Customer::class, 'ulid')->where('company_id', $companyId)],
            'location_ulid' => ['required', 'string', 'size:26', Rule::exists(Location::class, 'ulid')->where('company_id', $companyId)],
            'equipment_ulid' => ['nullable', 'string', 'size:26', Rule::exists(Equipment::class, 'ulid')->where('company_id', $companyId)],
            'equipment_ulids' => ['sometimes', 'array', 'max:20'],
            'equipment_ulids.*' => ['string', 'size:26', Rule::exists(Equipment::class, 'ulid')->where('company_id', $companyId)],
            'type_ulid' => ['required', 'string', 'size:26', Rule::exists(WorkOrderType::class, 'ulid')->where('company_id', $companyId)->where('is_active', true)],
            'priority_ulid' => ['required', 'string', 'size:26', Rule::exists(WorkOrderPriority::class, 'ulid')->where('company_id', $companyId)->where('is_active', true)],
            'scheduled_start_at' => ['nullable', 'date'],
            'scheduled_end_at' => ['nullable', 'date', 'after:scheduled_start_at'],
        ];
    }
}
