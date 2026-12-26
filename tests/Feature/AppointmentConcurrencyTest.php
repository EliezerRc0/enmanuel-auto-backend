<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Two requests that reserve the same slot at the same time cannot both
 * succeed. The guarantee is the exclusion constraint of PostgreSQL.
 *
 * The test uses two connections, so its fixtures are committed instead of kept
 * in the usual transaction, and are deleted afterwards. The conflicting row is written by the second
 * connection and committed, so the first connection sees it as committed and
 * the exclusion constraint rejects the overlapping row with the SQLSTATE 23P01
 * instead of waiting for a lock.
 */
class AppointmentConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE = 'America/New_York';

    /**
     * The SQLSTATE that PostgreSQL raises when an exclusion constraint rejects
     * a row.
     */
    private const EXCLUSION_VIOLATION = '23P01';

    private function date(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->addDays(3)->startOfDay();
    }

    private function instant(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($this->date()->format('Y-m-d').' '.$time, self::ZONE)->setTimezone('UTC');
    }

    private function seller(): Seller
    {
        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $this->date()->dayOfWeekIso,
            'start_time' => '09:00',
            'end_time' => '12:00',
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        return $seller;
    }

    /**
     * Open a second connection with the configuration of the default one.
     */
    private function secondConnection(): Connection
    {
        config(['database.connections.concurrent' => config('database.connections.'.config('database.default'))]);
        DB::purge('concurrent');

        return DB::connection('concurrent');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function row(Seller $seller, Customer $customer, array $attributes = []): array
    {
        $start = $this->instant('09:00');

        return array_merge([
            'id' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'seller_id' => $seller->id,
            'dealership_id' => $seller->dealership_id,
            'appointment_type' => 'general_consultation',
            'start_at' => $start,
            'end_at' => $start->copy()->addHour(),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes);
    }

    /**
     * Write a committed row from a second connection.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function commitFromSecondConnection(Seller $seller, Customer $customer, array $attributes = []): void
    {
        $concurrent = $this->secondConnection();
        $row = $this->row($seller, $customer, $attributes);

        $concurrent->table('appointments')->insert($row);

        DB::purge('concurrent');
    }

    /**
     * Commit every write of these tests so that both connections see them.
     *
     * The tests are skipped in SQLite, where the in-memory database only
     * survives inside the usual transaction.
     *
     * @return list<string>
     */
    protected function connectionsToTransact(): array
    {
        return DB::getDriverName() === 'pgsql' ? [] : [config('database.default')];
    }

    /**
     * Remove the committed rows, which would leak into the other tests.
     */
    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('TRUNCATE roles, users, dealerships, brands, customers CASCADE');
        }

        parent::tearDown();
    }

    /**
     * Insert an overlapping row and return the exception that rejected it.
     *
     * The insert runs inside a transaction so that the failure rolls back to a
     * savepoint and the surrounding transaction stays usable.
     */
    private function insertOverlapping(Seller $seller, Customer $customer, array $attributes = []): QueryException
    {
        try {
            DB::transaction(fn () => Appointment::create($this->row($seller, $customer, $attributes)));
        } catch (QueryException $exception) {
            return $exception;
        }

        $this->fail('The overlapping appointment must not be accepted.');
    }

    public function test_two_concurrent_bookings_cannot_take_the_same_slot_of_a_seller(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraints are implemented in PostgreSQL.');
        }

        $seller = $this->seller();
        $customer = Customer::factory()->create();

        $this->commitFromSecondConnection($seller, $customer);

        $exception = $this->insertOverlapping($seller, $customer);

        $this->assertSame(self::EXCLUSION_VIOLATION, $exception->getCode());
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_two_concurrent_test_drives_cannot_use_the_same_vehicle(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraints are implemented in PostgreSQL.');
        }

        $seller = $this->seller();
        $customer = Customer::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'status' => 'available']);

        $this->commitFromSecondConnection($seller, $customer, [
            'vehicle_id' => $vehicle->id,
            'appointment_type' => 'test_drive',
        ]);

        // The second test drive starts while the first one is still running.
        $exception = $this->insertOverlapping($seller, $customer, [
            'vehicle_id' => $vehicle->id,
            'appointment_type' => 'test_drive',
            'start_at' => $this->instant('09:30'),
            'end_at' => $this->instant('10:30'),
        ]);

        $this->assertSame(self::EXCLUSION_VIOLATION, $exception->getCode());
        $this->assertDatabaseCount('appointments', 1);
    }

    public function test_two_appointments_that_touch_do_not_overlap(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The exclusion constraints are implemented in PostgreSQL.');
        }

        $seller = $this->seller();
        $customer = Customer::factory()->create();

        $this->commitFromSecondConnection($seller, $customer, [
            'start_at' => $this->instant('09:00'),
            'end_at' => $this->instant('10:00'),
        ]);

        // The next appointment starts exactly when the previous one ends, so
        // the half open range does not overlap and the insert is accepted.
        Appointment::create($this->row($seller, $customer, [
            'start_at' => $this->instant('10:00'),
            'end_at' => $this->instant('11:00'),
        ]));

        $this->assertDatabaseCount('appointments', 2);
    }
}
