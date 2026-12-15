<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\ProjectCompany;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectRequest extends FormRequest
{
    use ProjectCompany;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Project::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['location_ulid', 'scope', 'start_date', 'end_date'] as $field) {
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
        $companyId = $this->companyId();

        return [
            'title' => ['required', 'string', 'max:200'],
            'scope' => ['nullable', 'string', 'max:5000'],
            'customer_ulid' => ['required', 'string', 'size:26', Rule::exists('customers', 'ulid')->where('company_id', $companyId)],
            'location_ulid' => ['nullable', 'string', 'size:26', Rule::exists('locations', 'ulid')->where('company_id', $companyId)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
