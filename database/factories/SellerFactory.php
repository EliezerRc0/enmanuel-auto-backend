<?php

namespace Database\Factories;

use App\Models\Dealership;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Seller>
 */
class SellerFactory extends Factory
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
            'dealership_id' => Dealership::factory(),
            'display_name' => fake()->name(),
            'slug' => 'seller-'.Str::uuid(),
        ];
    }
}
