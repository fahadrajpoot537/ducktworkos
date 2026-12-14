<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Company;
use App\Support\Settings\SettingCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class CompanySettingOverridesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = Company::query()->find($this->user()?->company_id);

        return $company instanceof Company && ($this->user()?->can('updateSettings', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'overrides' => ['present', 'array'],
            'overrides.*' => ['string'],
            'values' => ['present', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['overrides', 'values'] as $field) {
                $incoming = $this->input($field);

                if (! is_array($incoming)) {
                    return;
                }

                foreach ($incoming as $key => $value) {
                    $name = $field === 'overrides' ? $value : $key;

                    if (! is_string($name) || ! SettingCatalog::has($name)) {
                        $validator->errors()->add($field, 'Unknown setting.');

                        return;
                    }
                }
            }
        });
    }
}
