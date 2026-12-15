<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrderPriority;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderPriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $priority = $this->route('workOrderPriority');

        if ($priority instanceof WorkOrderPriority) {
            return $this->user()?->can('update', $priority) ?? false;
        }

        return $this->user()?->can('create', WorkOrderPriority::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $priority = $this->route('workOrderPriority');

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('work_order_priorities', 'slug')
                    ->where(fn ($query) => $query->where('company_id', app(TenantContext::class)->id()))
                    ->ignore($priority instanceof WorkOrderPriority ? $priority->id : null),
            ],
            'rank' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['boolean'],
        ];
    }
}
