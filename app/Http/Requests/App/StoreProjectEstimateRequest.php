<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Http\Requests\App\Concerns\ProjectCompany;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreProjectEstimateRequest extends FormRequest
{
    use ProjectCompany;

    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('estimate', $project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['required', 'string', Rule::in($this->categories())],
            'description' => ['required', 'string', 'max:200'],
            'quantity' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{1,3})?$/'],
            'unit_cost' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
            'unit_price' => ['required', 'string', 'regex:/^(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
        ];
    }
}
