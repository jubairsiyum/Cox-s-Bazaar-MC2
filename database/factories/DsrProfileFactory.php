<?php

namespace Database\Factories;

use App\Models\DsrProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DsrProfile>
 */
class DsrProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'representative_type' => 'dsr',
            'settlement_frequency' => 'weekly',
            'status' => 'active',
            'note' => null,
        ];
    }
}
