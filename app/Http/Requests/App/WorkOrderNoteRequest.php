<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;

final class WorkOrderNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');

        return $order instanceof WorkOrder && ($this->user()?->can('addNote', $order) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['required', 'string', 'max:20'],
            'client_uuid' => ['nullable', 'uuid'],
        ];
    }
}
