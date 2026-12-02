<?php

namespace Database\Factories;

use App\Models\DsrProfile;
use App\Models\DsrSettlement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DsrSettlement>
 */
class DsrSettlementFactory extends Factory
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
            'period_from' => today()->startOfWeek(),
            'period_to' => today()->endOfWeek(),
            'status' => 'draft',
            'issued_value' => 0,
            'sold_value' => 0,
            'collected_value' => 0,
            'deposited_value' => 0,
            'cash_held_value' => 0,
        ];
    }
}
