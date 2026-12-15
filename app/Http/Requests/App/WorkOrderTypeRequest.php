<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrderType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $type = $this->route('workOrderType');

        if ($type instanceof WorkOrderType) {
            return $this->user()?->can('update', $type) ?? false;
        }

        return $this->user()?->can('create', WorkOrderType::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->route('workOrderType');

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => [
                'required',
                'string',
                'max:80',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('work_order_types', 'slug')
                    ->where(fn ($query) => $query->where('company_id', app(TenantContext::class)->id()))
                    ->ignore($type instanceof WorkOrderType ? $type->id : null),
            ],
            'history_event_type' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'is_active' => ['boolean'],
        ];
    }
}
