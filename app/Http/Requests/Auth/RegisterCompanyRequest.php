<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\Security\PasswordDefaults;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', PasswordDefaults::rule()],
        ];
    }
}
