<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\VehicleFeature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VehicleCatalogSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $brands = [
                'Chevrolet', 'Toyota', 'Honda', 'Ford', 'GMC', 'Cadillac',
                'Hyundai', 'Kia', 'Nissan', 'BMW', 'Mercedes-Benz', 'Lexus',
            ];

            foreach ($brands as $name) {
                Brand::firstOrCreate(['name' => $name]);
            }

            $toyota = Brand::where('name', 'Toyota')->firstOrFail();
            $camry = $toyota->models()->firstOrCreate(['name' => 'Camry']);
            $camry->trims()->firstOrCreate(['name' => 'LE']);

            foreach ([
                'Apple CarPlay', 'Android Auto', '360 Camera', 'Leather Seats',
                'Bluetooth', 'Sunroof', 'Lane Assist', 'Blind Spot Monitoring',
                'Adaptive Cruise Control', 'Heated Seats', 'Remote Start',
            ] as $name) {
                VehicleFeature::firstOrCreate(['name' => $name]);
            }
        });
    }
}
