<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory()->state(['status' => 'sold']),
            'customer_id' => Customer::factory(),
            'seller_id' => fn (array $attributes) => Vehicle::findOrFail($attributes['vehicle_id'])->seller_id,
            'final_sale_price' => '23000.00',
            'payment_type' => 'cash',
            'commission_status' => 'pending',
            'sold_at' => now(),
        ];
    }
}
