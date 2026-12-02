<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Retailer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Retailer>
 */
class RetailerFactory extends Factory
{
    protected $model = Retailer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'retailer_code' => 'RTL-'.$this->faker->unique()->numerify('######'),
            'status' => 'active',
            'route_note' => null,
        ];
    }
}
