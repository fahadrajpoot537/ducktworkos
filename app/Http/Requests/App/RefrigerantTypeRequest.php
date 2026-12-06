<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\RefrigerantType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RefrigerantTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $type = $this->route('refrigerantType');

        if ($type instanceof RefrigerantType) {
            return $this->user()?->can('update', $type) ?? false;
        }

        return $this->user()?->can('create', RefrigerantType::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = $this->route('refrigerantType');

        return [
            'name' => ['required', 'string', 'max:80'],
            'slug' => [
                'required',
                'string',
                'max:80',
                Rule::unique('refrigerant_types', 'slug')
                    ->where(fn ($query) => $query->where('company_id', app(TenantContext::class)->id()))
                    ->ignore($type instanceof RefrigerantType ? $type->id : null),
            ],
            'is_phased_out' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
