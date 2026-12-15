<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

final class ApproveProjectEstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('approve', $project) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'approved_by_name' => ['required', 'string', 'max:120'],
        ];
    }
}
