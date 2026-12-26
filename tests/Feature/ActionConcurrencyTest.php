<?php

namespace Tests\Feature;

use App\Actions\Appointments\ExpirePendingAppointmentsAction;
use App\Actions\Appointments\ScheduleAppointmentAction;
use App\Actions\Inventory\ChangeVehiclePriceAction;
use App\Actions\Inventory\DeleteVehicleImageAction;
use App\Actions\Inventory\SetPrimaryVehicleImageAction;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Dealership;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Models\VehiclePriceHistory;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Two operations that reach the same rows at the same time are applied one
 * after the other.
 *
 * The first operation runs in an open transaction of the test. The second one
 * runs in another process and must be seen waiting for the first one before
 * the transaction is committed, so the overlap does not depend on timing.
 */
class ActionConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE = 'America/New_York';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks between sessions are verified in PostgreSQL.');
        }
    }

    /**
     * Commit every write so that the other process sees it. SQLite, where the
     * tests are skipped, keeps the usual transaction.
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
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            DB::statement('TRUNCATE roles, users, dealerships, brands, customers CASCADE');
        }

        parent::tearDown();
    }

    /**
     * Run the first operation, start the competing one while the first is
     * still uncommitted, and return the outcome of the competing one.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function compete(Closure $first, string $action, array $arguments): string
    {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/run-competing-action.php'), $action, json_encode($arguments, JSON_THROW_ON_ERROR)],
            timeout: 30,
        );

        DB::beginTransaction();
        $first();
        $process->start();
        $this->waitUntilBlocked($process);
        DB::commit();

        $process->wait();

        return trim($process->getOutput().$process->getErrorOutput());
    }

    /**
     * Wait until another session is blocked by the transaction of the test.
     */
    private function waitUntilBlocked(Process $process): void
    {
        $deadline = microtime(true) + 20;

        while (microtime(true) < $deadline) {
            $blocked = DB::scalar(
                'SELECT EXISTS (SELECT 1 FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY (pg_blocking_pids(pid)))'
            );

            if ($blocked) {
                return;
            }

            if (! $process->isRunning()) {
                $this->fail('The competing operation did not wait: '.$process->getOutput().$process->getErrorOutput());
            }

            usleep(20_000);
        }

        $this->fail('The competing operation never reached the locked rows.');
    }

    private function image(Vehicle $vehicle, int $order, bool $primary = false): VehicleImage
    {
        return VehicleImage::create([
            'vehicle_id' => $vehicle->id,
            'image_url' => "https://images.example.test/{$order}.png",
            'storage_key' => "vehicles/{$vehicle->id}/{$order}.png",
            'is_primary' => $primary,
            'display_order' => $order,
        ]);
    }

    private function slot(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONE)->addDays(3)->startOfDay()->setTime(9, 0)->setTimezone('UTC');
    }

    /**
     * A seller whose only slot is held by a request that already expired.
     */
    private function sellerWithStaleRequest(): Seller
    {
        $dealership = Dealership::factory()->create(['timezone' => self::ZONE]);
        $seller = Seller::factory()->create(['dealership_id' => $dealership->id]);

        SellerAvailability::create([
            'seller_id' => $seller->id,
            'day_of_week' => $this->slot()->setTimezone(self::ZONE)->dayOfWeekIso,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'slot_duration_minutes' => 60,
            'is_active' => true,
        ]);

        $stale = Appointment::factory()->create([
            'seller_id' => $seller->id,
            'dealership_id' => $dealership->id,
            'start_at' => $this->slot(),
            'end_at' => $this->slot()->addHour(),
            'status' => AppointmentStatus::Pending->value,
        ]);

        DB::table('appointments')->where('id', $stale->id)->update([
            'created_at' => now()->subMinutes(config('appointments.pending_ttl_minutes') + 60),
        ]);

        return $seller;
    }

    /**
     * @return array<string, mixed>
     */
    private function booking(Seller $seller, string $email, string $phone): array
    {
        return [
            'seller_id' => $seller->id,
            'appointment_type' => 'general_consultation',
            'start_at' => $this->slot()->toIso8601String(),
            'first_name' => 'Ana',
            'last_name' => 'Perez',
            'email' => $email,
            'phone' => $phone,
        ];
    }

    private function assertSlotHasOneBookingAndOneExpiration(): void
    {
        $this->assertDatabaseCount('appointments', 2);
        $this->assertSame(1, Appointment::where('status', AppointmentStatus::Pending->value)->count());
        $this->assertSame(1, Appointment::where('cancellation_reason', 'expired')->count());
        $this->assertSame(1, DB::table('appointment_status_history')->where('new_status', 'cancelled')->count());
    }

    public function test_concurrent_price_changes_keep_a_chained_history(): void
    {
        $seller = Seller::factory()->create();
        $vehicle = Vehicle::factory()->create(['seller_id' => $seller->id, 'price' => '20000.00']);
        $actor = $seller->user;

        $outcome = $this->compete(
            fn () => app(ChangeVehiclePriceAction::class)->execute($actor, $vehicle, '21000.00'),
            'change-price',
            ['actor' => $actor->id, 'vehicle' => $vehicle->id, 'price' => '22000.00'],
        );

        $this->assertSame('ok', $outcome);
        $this->assertEquals('22000.00', $vehicle->fresh()->price);
        $this->assertDatabaseCount('vehicle_price_history', 2);

        // The second change replaced the price of the first one, not the
        // price that was current when it started.
        $second = VehiclePriceHistory::where('new_price', '22000.00')->sole();
        $this->assertEquals('21000.00', $second->previous_price);
    }

    public function test_concurrent_primary_image_changes_leave_one_primary_image(): void
    {
        $vehicle = Vehicle::factory()->create();
        $this->image($vehicle, 1, primary: true);
        $second = $this->image($vehicle, 2);
        $third = $this->image($vehicle, 3);

        $outcome = $this->compete(
            fn () => app(SetPrimaryVehicleImageAction::class)->execute($vehicle, $second),
            'set-primary-image',
            ['vehicle' => $vehicle->id, 'image' => $third->id],
        );

        $this->assertSame('ok', $outcome);
        $this->assertSame([$third->id], VehicleImage::where('is_primary', true)->pluck('id')->all());
    }

    public function test_deleting_the_primary_image_while_another_is_chosen_leaves_one_primary_image(): void
    {
        Storage::fake(config('vehicle_images.disk'));
        $vehicle = Vehicle::factory()->create();
        $first = $this->image($vehicle, 1, primary: true);
        $this->image($vehicle, 2);
        $third = $this->image($vehicle, 3);

        $outcome = $this->compete(
            fn () => app(DeleteVehicleImageAction::class)->execute($vehicle, $first),
            'set-primary-image',
            ['vehicle' => $vehicle->id, 'image' => $third->id],
        );

        $this->assertSame('ok', $outcome);
        $this->assertDatabaseCount('vehicle_images', 2);
        $this->assertSame([$third->id], VehicleImage::where('is_primary', true)->pluck('id')->all());
    }

    public function test_a_slot_can_be_booked_while_its_stale_request_expires(): void
    {
        $seller = $this->sellerWithStaleRequest();

        $outcome = $this->compete(
            fn () => app(ExpirePendingAppointmentsAction::class)->execute(),
            'schedule-appointment',
            $this->booking($seller, 'ana@example.test', '(305) 555-0134'),
        );

        $this->assertSame('ok', $outcome);
        $this->assertSlotHasOneBookingAndOneExpiration();
    }

    public function test_only_one_of_two_bookings_takes_the_slot_released_by_an_expiration(): void
    {
        $seller = $this->sellerWithStaleRequest();

        $outcome = $this->compete(
            fn () => app(ScheduleAppointmentAction::class)->execute(
                $this->booking($seller, 'ana@example.test', '(305) 555-0134')
            ),
            'schedule-appointment',
            $this->booking($seller, 'luis@example.test', '(305) 555-0177'),
        );

        $this->assertStringStartsWith(ConflictHttpException::class, $outcome);
        $this->assertSlotHasOneBookingAndOneExpiration();
    }
}
