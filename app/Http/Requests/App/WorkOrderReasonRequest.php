<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrder;
use Illuminate\Foundation\Http\FormRequest;

final class WorkOrderReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('workOrder');
        $ability = $this->route()?->getActionMethod();

        if (! $order instanceof WorkOrder || ! is_string($ability) || ! in_array($ability, ['hold', 'cancel', 'reopen'], true)) {
            return false;
        }

        return $this->user()?->can($ability, $order) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
