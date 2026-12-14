<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\RoleName;
use App\Support\Settings\SettingCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class PlatformSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->is_super_admin === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'values' => ['required', 'array'],
            'roles' => ['required', 'array'],
            'roles.*' => ['array'],
            'roles.*.*' => ['string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $values = $this->input('values');

            if (! is_array($values)) {
                return;
            }

            foreach ($values as $key => $value) {
                if (! is_string($key) || ! SettingCatalog::has($key)) {
                    $validator->errors()->add('values', 'Unknown setting.');

                    return;
                }
            }

            $roles = $this->input('roles');

            if (! is_array($roles)) {
                return;
            }

            $known = array_map(static fn (RoleName $role): string => $role->value, RoleName::cases());

            foreach ($roles as $name => $permissions) {
                if (! is_string($name) || ! in_array($name, $known, true) || ! is_array($permissions)) {
                    $validator->errors()->add('roles', 'Unknown role.');

                    return;
                }
            }
        });
    }
}
