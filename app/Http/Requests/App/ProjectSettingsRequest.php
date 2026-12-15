<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

final class ProjectSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings', Project::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'over_budget_threshold_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'default_markup_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'default_contingency_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'retainage_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'cost_categories' => ['required', 'string', 'max:200'],
            'over_budget_notify' => ['required', 'boolean'],
        ];
    }
}
