<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'status' => CompanyStatus::Active,
            'trial_ends_at' => null,
            'plan' => 'foundation',
            'timezone' => 'America/Chicago',
            'locale' => 'en',
            'currency' => 'USD',
        ];
    }

    public function trial(): static
    {
        return $this->state(fn (): array => [
            'status' => CompanyStatus::Trial,
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => [
            'status' => CompanyStatus::Suspended,
        ]);
    }
}
