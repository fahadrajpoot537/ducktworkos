<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;

final class WorkOrderChecklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('fillChecklist', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'value_check' => ['nullable', 'boolean'],
            'value_number' => ['nullable', 'numeric'],
            'value_text' => ['nullable', 'string', 'max:5000'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }
}
