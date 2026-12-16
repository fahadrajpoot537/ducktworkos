<?php

declare(strict_types=1);

namespace App\Http\Requests\App;

use App\Models\Technician;
use App\Support\Security\PasswordDefaults;
use Illuminate\Foundation\Http\FormRequest;

final class TechnicianRequest extends FormRequest
{
    public function authorize(): bool
    {
        $technician = $this->route('technician');

        if ($technician instanceof Technician) {
            return $this->user()?->can('update', $technician) ?? false;
        }

        return $this->user()?->can('create', Technician::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'confirmed', PasswordDefaults::rule()],
            'phone' => ['nullable', 'string', 'max:40'],
            'employee_code' => ['nullable', 'string', 'max:40'],
            'hired_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'active' => ['required', 'boolean'],
            'user_ulid' => ['nullable', 'string', 'size:26'],
            'skills' => ['array'],
            'skills.*.skill' => ['required', 'string', 'size:26'],
            'skills.*.proficiency' => ['required', 'integer', 'min:1', 'max:5'],
            'skills.*.certification_number' => ['nullable', 'string', 'max:80'],
            'skills.*.certified_at' => ['nullable', 'date'],
            'skills.*.expires_at' => ['nullable', 'date'],
        ];
    }
}
