<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AppointmentSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Exclusion constraints require PostgreSQL.');
        }
    }

    private function seller(): Seller
    {
        $user = User::factory()->create();
        $dealership = Dealership::create(['name' => 'Example Motors']);

        return Seller::create(['user_id' => $user->id, 'dealership_id' => $dealership->id, 'display_name' => 'Ana', 'slug' => 'ana']);
    }

    private function appointment(Seller $seller, string $start, string $end, string $status = 'pending'): Appointment
    {
        $customer = Customer::create(['first_name' => 'Ana', 'last_name' => 'Perez', 'email' => 'ana@example.test']);

        return Appointment::create([
            'customer_id' => $customer->id, 'seller_id' => $seller->id, 'dealership_id' => $seller->dealership_id,
            'appointment_type' => 'general_consultation', 'start_at' => $start, 'end_at' => $end, 'status' => $status,
        ]);
    }

    public function test_adjacent_and_cancelled_appointments_do_not_conflict(): void
    {
        $seller = $this->seller();
        $first = $this->appointment($seller, '2030-01-01 10:00:00+00', '2030-01-01 11:00:00+00');
        $next = $this->appointment($seller, '2030-01-01 11:00:00+00', '2030-01-01 12:00:00+00');
        $cancelled = $this->appointment($seller, '2030-01-01 10:30:00+00', '2030-01-01 11:30:00+00', 'cancelled');

        $this->assertNotSame($first->id, $next->id);
        $this->assertSame(AppointmentStatus::Cancelled, $cancelled->status);
    }

    public function test_postgresql_connection_stores_appointment_instants_in_utc(): void
    {
        $seller = $this->seller();
        $appointment = $this->appointment($seller, '2030-01-01 10:00:00+00', '2030-01-01 11:00:00+00')->fresh();

        $this->assertSame('UTC', DB::selectOne("select current_setting('TimeZone') as timezone")->timezone);
        $this->assertSame('2030-01-01T10:00:00+00:00', $appointment->start_at->toIso8601String());
    }

    public function test_overlapping_appointments_for_the_same_seller_are_rejected(): void
    {
        $seller = $this->seller();
        $this->appointment($seller, '2030-01-01 10:00:00+00', '2030-01-01 11:00:00+00');

        $this->expectException(QueryException::class);
        $this->appointment($seller, '2030-01-01 10:30:00+00', '2030-01-01 11:30:00+00');
    }

    public function test_active_availability_intervals_cannot_overlap(): void
    {
        $seller = $this->seller();
        SellerAvailability::create(['seller_id' => $seller->id, 'day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'slot_duration_minutes' => 30]);
        SellerAvailability::create(['seller_id' => $seller->id, 'day_of_week' => 1, 'start_time' => '12:00', 'end_time' => '13:00', 'slot_duration_minutes' => 30]);

        $this->expectException(QueryException::class);
        SellerAvailability::create(['seller_id' => $seller->id, 'day_of_week' => 1, 'start_time' => '11:30', 'end_time' => '12:30', 'slot_duration_minutes' => 30]);
    }

    public function test_concurrent_reservation_waits_then_conflicts_after_commit(): void
    {
        $seller = $this->seller();
        $customer = Customer::create(['first_name' => 'Luis', 'last_name' => 'Perez', 'email' => 'luis@example.test']);
        $attributes = [
            'customer_id' => $customer->id, 'seller_id' => $seller->id, 'dealership_id' => $seller->dealership_id,
            'appointment_type' => 'general_consultation', 'start_at' => '2030-01-01 10:00:00+00',
            'end_at' => '2030-01-01 11:00:00+00', 'status' => 'pending',
        ];

        DB::commit();
        config(['database.connections.concurrent_test' => config('database.connections.pgsql')]);
        $other = DB::connection('concurrent_test');
        $appointment = null;

        try {
            DB::beginTransaction();
            $appointment = Appointment::create($attributes);
            $other->beginTransaction();
            $this->assertTrue(DB::connection()->getPdo()->inTransaction());
            $this->assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $other->selectOne('select pg_backend_pid() as pid')->pid);
            $this->assertSame(DB::selectOne('select current_database() as name')->name, $other->selectOne('select current_database() as name')->name);
            $other->statement("SET LOCAL lock_timeout = '300ms'");
            try {
                $other->table('appointments')->insert(['id' => (string) Str::uuid()] + $attributes);
                $this->fail('The concurrent reservation did not wait for the first transaction.');
            } catch (QueryException $exception) {
                $this->assertSame('55P03', $exception->errorInfo[0]);
            }
            $other->rollBack();
            DB::commit();

            try {
                $other->table('appointments')->insert(['id' => (string) Str::uuid()] + $attributes);
                $this->fail('The conflicting reservation was accepted after commit.');
            } catch (QueryException $exception) {
                $this->assertSame('23P01', $exception->errorInfo[0]);
            }
        } finally {
            if ($other->transactionLevel() > 0) {
                $other->rollBack();
            }
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($appointment !== null) {
                DB::table('appointments')->where('id', $appointment->id)->delete();
            }
            DB::table('customers')->where('id', $customer->id)->delete();
            DB::table('sellers')->where('id', $seller->id)->delete();
            DB::table('dealerships')->where('id', $seller->dealership_id)->delete();
            DB::table('users')->where('id', $seller->user_id)->delete();
            DB::purge('concurrent_test');
            DB::beginTransaction();
        }
    }
}
