<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('uploadFile', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'file' => ['required', 'file'],
            'kind' => ['required', 'string', Rule::in(['photo', 'document'])],
            'checklist_item_ulid' => ['nullable', 'string', 'size:26', Rule::exists(WorkOrderChecklistItem::class, 'ulid')->where('company_id', $companyId)],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }
}
