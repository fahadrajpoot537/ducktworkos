<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectPhaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('update', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        foreach (['planned_start', 'planned_end'] as $field) {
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
            'sequence' => ['required', 'integer', 'min:1', 'max:999'],
            'planned_start' => ['nullable', 'date'],
            'planned_end' => ['nullable', 'date', 'after_or_equal:planned_start'],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'status' => ['required', 'string', Rule::in(['planned', 'in_progress', 'completed'])],
            'completion_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }
}
