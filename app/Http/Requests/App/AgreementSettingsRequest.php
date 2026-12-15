<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\AgreementTemplate;
use Illuminate\Foundation\Http\FormRequest;

final class AgreementSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', AgreementTemplate::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lead_days' => ['required', 'integer', 'min:0', 'max:365'],
            'visit_window_days' => ['required', 'integer', 'min:0', 'max:365'],
            'missed_grace_days' => ['required', 'integer', 'min:0', 'max:365'],
            'reminder_offsets' => ['required', 'string', 'max:80'],
            'renewal_buckets' => ['required', 'string', 'max:80'],
            'usage_warn_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'reminders_enabled' => ['required', 'boolean'],
            'reminder_intro' => ['required', 'string', 'max:2000'],
        ];
    }
}
