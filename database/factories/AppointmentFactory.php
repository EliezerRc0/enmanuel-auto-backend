<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Seller;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'seller_id' => Seller::factory(),
            'dealership_id' => fn (array $attributes) => Seller::findOrFail($attributes['seller_id'])->dealership_id,
            'appointment_type' => 'general_consultation',
            'start_at' => now()->addDays(7)->startOfHour(),
            'end_at' => now()->addDays(7)->startOfHour()->addHour(),
            'status' => 'pending',
        ];
    }
}
