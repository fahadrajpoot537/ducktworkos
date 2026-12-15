<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

final class StoreChangeOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('changeOrder', $project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:2000'],
            'amount' => ['required', 'string', 'regex:/^-?(?:0|[1-9]\d*)(?:\.\d{2})?$/'],
        ];
    }
}
