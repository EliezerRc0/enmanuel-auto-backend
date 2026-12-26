<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AccessScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_sellers_and_admins_are_scoped_to_their_authorized_resources(): void
    {
        $dealership = Dealership::factory()->create();
        $otherDealership = Dealership::factory()->create();
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $colleague = Seller::factory()->create(['dealership_id' => $dealership->id]);
        $otherSeller = Seller::factory()->create(['dealership_id' => $otherDealership->id]);
        $owner = $seller->user->fresh();
        $otherUser = $colleague->user->fresh();
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'dealership_id' => $dealership->id])->fresh();
        $otherAdmin = User::factory()->create(['role_id' => $adminRole->id, 'dealership_id' => $otherDealership->id])->fresh();
        $superRole = Role::firstOrCreate(['name' => 'super_admin']);
        $superAdmin = User::factory()->create(['role_id' => $superRole->id])->fresh();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id]);
        $customer = Customer::factory()->create();
        $lead = Lead::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);
        $appointment = Appointment::factory()->create(['customer_id' => $customer->id, 'seller_id' => $seller->id]);
        $vehicle->update(['status' => 'sold']);
        $sale = Sale::factory()->create(['customer_id' => $customer->id, 'vehicle_id' => $vehicle->id]);
        $foreignVehicle = Vehicle::factory()->create(['seller_id' => $otherSeller->id]);

        foreach ([$vehicle, $lead, $appointment, $sale, $customer] as $resource) {
            $this->assertTrue(Gate::forUser($owner)->allows('view', $resource));
            $this->assertTrue(Gate::forUser($admin)->allows('view', $resource));
            $this->assertTrue(Gate::forUser($superAdmin)->allows('view', $resource));
            $this->assertSame(404, Gate::forUser($otherUser)->inspect('view', $resource)->status());
            $this->assertSame(404, Gate::forUser($otherAdmin)->inspect('view', $resource)->status());
        }

        $scope = app(AccessScope::class);
        $this->assertEqualsCanonicalizing([$vehicle->id], $scope->sellerOwned(Vehicle::query(), $owner)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$vehicle->id], $scope->sellerOwned(Vehicle::query(), $admin)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$vehicle->id, $foreignVehicle->id], $scope->sellerOwned(Vehicle::query(), $superAdmin)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$customer->id], $scope->customers(Customer::query(), $owner)->pluck('id')->all());
    }

    public function test_inactive_or_unassigned_users_have_no_scope(): void
    {
        $user = User::factory()->create(['is_active' => false])->fresh();
        $unassigned = User::factory()->create()->fresh();
        $scope = app(AccessScope::class);

        $this->assertFalse($scope->canAccess($user));
        $this->assertFalse($scope->canAccess($unassigned));
        $this->assertFalse(Gate::forUser($unassigned)->allows('viewAny', Vehicle::class));
    }

    public function test_http_request_for_another_sellers_vehicle_returns_not_found(): void
    {
        $seller = Seller::factory()->create();
        $otherSeller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $otherSeller->id]);
        Route::middleware(['api', 'auth:sanctum', EnsureUserIsActive::class])
            ->get('/api/v1/test-vehicles/{vehicle}', function (Vehicle $vehicle) {
                Gate::authorize('view', $vehicle);

                return response()->noContent();
            });

        $this->actingAs($seller->user)->getJson('/api/v1/test-vehicles/'.$vehicle->id)->assertNotFound();
    }
}
