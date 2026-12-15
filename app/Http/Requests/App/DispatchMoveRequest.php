<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Technician;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DispatchMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('reschedule', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'technician_ulid' => ['required', 'string', 'size:26', Rule::exists(Technician::class, 'ulid')->where('company_id', $companyId)->where('status', 'active')],
            'scheduled_start_at' => ['required', 'date'],
            'scheduled_end_at' => ['required', 'date', 'after:scheduled_start_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'technician_ulid.exists' => 'Choose an active technician.',
        ];
    }
}
