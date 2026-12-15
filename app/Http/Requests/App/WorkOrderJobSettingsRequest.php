<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\WorkOrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderJobSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', WorkOrderType::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'availability_policy' => ['required', Rule::in(['warn', 'block'])],
            'notifications' => ['required', 'array'],
            'notifications.job_scheduled' => ['required', 'boolean'],
            'notifications.job_assigned' => ['required', 'boolean'],
            'notifications.quote_sent' => ['required', 'boolean'],
            'notifications.invoice_sent' => ['required', 'boolean'],
        ];
    }
}
