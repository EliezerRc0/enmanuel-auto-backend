<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\Seller;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'seller_id' => Seller::factory(),
            'dealership_id' => fn (array $attributes) => Seller::findOrFail($attributes['seller_id'])->dealership_id,
            'vehicle_model_id' => fn () => Brand::firstOrCreate(['name' => 'Toyota'])->models()->firstOrCreate(['name' => 'Camry'])->id,
            'vin' => fake()->unique()->numerify('1HGCM82633A######'),
            'stock_number' => 'ST-'.Str::uuid(),
            'year' => 2023,
            'price' => '24000.00',
            'mileage' => 12000,
            'condition' => 'used',
            'body_type' => 'sedan',
            'exterior_color' => 'white',
            'transmission' => 'automatic',
            'fuel_type' => 'gasoline',
            'drivetrain' => 'fwd',
            'status' => 'available',
            'slug' => 'vehicle-'.Str::uuid(),
        ];
    }
}
