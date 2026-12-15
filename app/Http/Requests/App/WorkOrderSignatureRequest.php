<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderSignatureRequest extends FormRequest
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
            'signer_name' => ['required', 'string', 'max:120'],
            'checklist_item_ulid' => ['nullable', 'string', 'size:26', Rule::exists(WorkOrderChecklistItem::class, 'ulid')->where('company_id', $companyId)],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }
}
