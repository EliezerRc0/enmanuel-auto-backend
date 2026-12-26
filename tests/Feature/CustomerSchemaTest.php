<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_has_uuid_and_marketing_consent_is_disabled_by_default(): void
    {
        $customer = Customer::create([
            'first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test',
        ])->fresh();

        $this->assertTrue(Str::isUuid($customer->id));
        $this->assertFalse($customer->marketing_consent);
        $this->assertNull($customer->consent_at);
        $customer->delete();
        $this->assertSoftDeleted($customer);
    }

    public function test_postgresql_rejects_customers_without_contact_information(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This constraint is implemented in PostgreSQL.');
        }

        $this->expectException(QueryException::class);
        Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => '  ']);
    }
}
