<?php

namespace Tests\Feature;

use App\Models\Dealership;
use App\Models\Role;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrganizationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_dealerships_use_uuids_and_are_soft_deleted(): void
    {
        $dealership = Dealership::create(['name' => 'Example Motors']);
        $dealership->refresh();

        $this->assertTrue(Str::isUuid($dealership->id));
        $this->assertSame('America/New_York', $dealership->timezone);
        $this->assertTrue($dealership->is_active);

        $dealership->delete();

        $this->assertSoftDeleted($dealership);
    }

    public function test_role_names_are_unique(): void
    {
        Role::create(['name' => 'admin']);

        $this->expectException(QueryException::class);
        Role::create(['name' => 'admin']);
    }

    public function test_seller_is_linked_to_the_user_and_dealership(): void
    {
        $user = User::factory()->create();
        $dealership = Dealership::create(['name' => 'Example Motors']);
        $seller = Seller::create([
            'user_id' => $user->id,
            'dealership_id' => $dealership->id,
            'display_name' => 'Ana',
            'slug' => 'ana',
        ]);

        $this->assertTrue($user->seller->is($seller));
        $this->assertTrue($seller->dealership->is($dealership));
        $this->assertTrue($seller->user->role->is($user->role));
    }

    public function test_a_user_cannot_have_two_seller_profiles(): void
    {
        $user = User::factory()->create();
        $dealership = Dealership::create(['name' => 'Example Motors']);
        Seller::create(['user_id' => $user->id, 'dealership_id' => $dealership->id, 'display_name' => 'Ana', 'slug' => 'ana']);

        $this->expectException(QueryException::class);
        Seller::create(['user_id' => $user->id, 'dealership_id' => $dealership->id, 'display_name' => 'Ana', 'slug' => 'ana-two']);
    }
}
