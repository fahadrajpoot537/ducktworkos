<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\User;
use App\Models\WorkOrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WorkOrderJobSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && ($user->can('create', WorkOrderType::class) || $user->can('billing-settings.manage'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_rate_bps' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000'],
            'availability_policy' => ['required_with:tax_rate_bps', Rule::in(['warn', 'block'])],
            'notifications' => ['sometimes', 'required', 'array'],
            'notifications.job_scheduled' => ['required_with:notifications', 'boolean'],
            'notifications.job_assigned' => ['required_with:notifications', 'boolean'],
            'notifications.quote_sent' => ['required_with:notifications', 'boolean'],
            'notifications.invoice_sent' => ['required_with:notifications', 'boolean'],
        ];
    }
}
