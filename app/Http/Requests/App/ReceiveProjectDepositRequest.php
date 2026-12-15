<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReceiveProjectDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('deposit', $project) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('reference') === '') {
            $this->merge(['reference' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(['cash', 'check', 'card', 'transfer', 'other'])],
            'reference' => ['nullable', 'string', 'max:80'],
        ];
    }
}
