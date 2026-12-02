<?php

namespace Database\Factories;

use App\Models\DsrProfile;
use App\Models\DsrStockMovement;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DsrStockMovement>
 */
class DsrStockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'dsr_profile_id' => DsrProfile::factory(),
            'unit_id' => Unit::factory(),
            'type' => 'issue',
            'quantity' => 1,
            'unit_value' => 0,
            'movement_date' => now(),
        ];
    }
}
