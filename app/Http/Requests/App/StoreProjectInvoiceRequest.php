<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\ProjectCompany;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectInvoiceRequest extends FormRequest
{
    use ProjectCompany;

    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('invoice', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('milestone_ulid') === '') {
            $this->merge(['milestone_ulid' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['deposit', 'progress', 'final'])],
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'milestone_ulid' => ['nullable', 'string', 'size:26', Rule::exists('project_milestones', 'ulid')->where('company_id', $this->companyId())],
        ];
    }
}
