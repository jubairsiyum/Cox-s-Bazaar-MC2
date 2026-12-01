<?php

namespace Database\Factories;

use App\Models\DsrRetailer;
use App\Models\DsrProfile;
use App\Models\Retailer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DsrRetailer>
 */
class DsrRetailerFactory extends Factory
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
            'retailer_id' => Retailer::factory(),
            'assigned_from' => today(),
            'assigned_until' => null,
            'active' => true,
        ];
    }
}
