<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\ProjectCompany;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectMilestoneRequest extends FormRequest
{
    use ProjectCompany;

    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('update', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['planned_on', 'phase_ulid'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phase_ulid' => ['nullable', 'string', 'size:26', Rule::exists('project_phases', 'ulid')->where('company_id', $this->companyId())],
            'sequence' => ['required', 'integer', 'min:1', 'max:999'],
            'planned_on' => ['nullable', 'date'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'status' => ['required', 'string', Rule::in(['planned', 'in_progress', 'completed'])],
            'completion_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'billing_milestone' => ['required', 'boolean'],
        ];
    }
}
