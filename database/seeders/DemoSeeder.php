<?php

namespace Database\Seeders;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demonstration data cannot be loaded in production.');
        }

        $password = config('demo.password');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set DEMO_PASSWORD before loading demonstration data.');
        }

        DB::transaction(function () use ($password): void {
            $this->call([RoleSeeder::class, VehicleCatalogSeeder::class]);

            User::firstOrCreate(['email' => 'superadmin@example.test'], [
                'role_id' => Role::where('name', 'super_admin')->firstOrFail()->id,
                'first_name' => 'Demo', 'last_name' => 'Super Admin', 'password' => $password,
            ]);

            if (Seller::where('slug', 'demo-seller')->exists()) {
                return;
            }

            $dealership = Dealership::create(['name' => 'Example Miami Motors', 'city' => 'Miami', 'state' => 'FL']);
            $admin = Role::where('name', 'admin')->firstOrFail();
            $sellerRole = Role::where('name', 'seller')->firstOrFail();
            User::create([
                'role_id' => $admin->id, 'dealership_id' => $dealership->id, 'first_name' => 'Demo',
                'last_name' => 'Admin', 'email' => 'admin@example.test', 'password' => $password,
            ]);
            $sellerUser = User::create([
                'role_id' => $sellerRole->id, 'first_name' => 'Demo', 'last_name' => 'Seller',
                'email' => 'seller@example.test', 'password' => $password,
            ]);
            $seller = Seller::create([
                'user_id' => $sellerUser->id, 'dealership_id' => $dealership->id,
                'display_name' => 'Demo Seller', 'slug' => 'demo-seller',
                'whatsapp_number' => config('demo.whatsapp_number') ?: null,
            ]);

            $available = Vehicle::factory()->create(['seller_id' => $seller->id, 'dealership_id' => $dealership->id, 'is_published' => true, 'published_at' => now()]);
            $sold = Vehicle::factory()->create(['seller_id' => $seller->id, 'dealership_id' => $dealership->id, 'status' => 'sold']);
            $customer = Customer::factory()->create();
            $lead = Lead::factory()->create([
                'customer_id' => $customer->id, 'seller_id' => $seller->id,
                'vehicle_id' => $available->id, 'status' => 'appointment_scheduled',
            ]);
            $soldLead = Lead::factory()->create([
                'customer_id' => $customer->id, 'seller_id' => $seller->id,
                'vehicle_id' => $sold->id, 'status' => 'won',
            ]);

            foreach (range(1, 6) as $day) {
                SellerAvailability::create([
                    'seller_id' => $seller->id, 'day_of_week' => $day, 'start_time' => '09:00',
                    'end_time' => '18:00', 'slot_duration_minutes' => 60,
                ]);
            }
            $start = now('America/New_York')->startOfWeek()->addWeek()->setTime(10, 0)->utc();
            Appointment::create([
                'customer_id' => $customer->id, 'seller_id' => $seller->id, 'dealership_id' => $dealership->id,
                'vehicle_id' => $available->id, 'lead_id' => $lead->id, 'appointment_type' => 'test_drive',
                'start_at' => $start, 'end_at' => $start->copy()->addHour(), 'status' => 'pending',
            ]);
            Sale::create([
                'vehicle_id' => $sold->id, 'customer_id' => $customer->id, 'seller_id' => $seller->id,
                'lead_id' => $soldLead->id, 'final_sale_price' => '23000.00', 'payment_type' => 'cash',
                'commission_status' => 'pending', 'sold_at' => now()->subDay(),
            ]);
        });
    }
}
