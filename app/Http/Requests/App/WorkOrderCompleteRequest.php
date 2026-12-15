<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\RecommendedAction;
use App\Models\WorkOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderCompleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('complete', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(TenantContext::class)->id();

        return [
            'completion_summary' => ['required', 'string', 'max:5000'],
            'failure_found' => ['required', 'boolean'],
            'recommended_next_action' => ['required', 'string', 'max:40', Rule::exists(RecommendedAction::class, 'slug')->where('company_id', $companyId)->where('is_active', true)],
        ];
    }
}
