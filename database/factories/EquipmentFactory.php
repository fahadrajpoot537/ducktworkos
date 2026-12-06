<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Equipment>
 */
class EquipmentFactory extends Factory
{
    protected $model = Equipment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory(),
            'manufacturer' => fake()->randomElement(['Carrier', 'Trane', 'Lennox', 'Daikin', 'York']),
            'model' => strtoupper(fake()->bothify('??-####')),
            'serial_number' => strtoupper(fake()->bothify('SN########')),
            'tonnage' => fake()->randomElement([2.5, 3.0, 4.0, 5.0, 7.5, 10.0]),
            'refrigerant_type' => fake()->randomElement(['R-410A', 'R-454B', 'R-32']),
            'install_date' => fake()->date(),
            'warranty_expiry' => fake()->dateTimeBetween('now', '+5 years')->format('Y-m-d'),
            'status' => EquipmentStatus::Active,
        ];
    }
}
