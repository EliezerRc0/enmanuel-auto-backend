<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Models\Appointment;
use App\Models\Seller;
use App\Models\SellerAvailability;
use App\Models\SellerAvailabilityException;
use App\Support\LocalTime;
use App\Support\PublicSeller;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Collection;

final class GetAvailableAppointmentSlotsAction
{
    /**
     * Compute the free slots of a seller for a local date of the dealership.
     *
     * The slots are generated from the active recurring intervals of the day
     * and then filtered against the exceptions, the appointments that block the
     * seller and, for a test drive, the test drives that block the vehicle. A
     * local time that does not exist or that is ambiguous is not offered.
     *
     * @return list<array{start_at: CarbonImmutable, end_at: CarbonImmutable}>
     */
    public function execute(
        Seller $seller,
        CarbonImmutable $localDate,
        ?AppointmentType $type = null,
        ?string $vehicleId = null,
        ?string $excludeAppointmentId = null,
    ): array {
        $timezone = new DateTimeZone(PublicSeller::timezoneOf($seller));

        $intervals = SellerAvailability::where('seller_id', $seller->getKey())
            ->where('day_of_week', $localDate->dayOfWeekIso)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $candidates = $this->generateCandidates($intervals, $localDate, $timezone);

        if ($candidates === []) {
            return [];
        }

        $busy = $this->busyRanges(
            $seller,
            $candidates[0]['start_at'],
            max(array_column($candidates, 'end_at')),
            $type,
            $vehicleId,
            $excludeAppointmentId,
        );

        $now = CarbonImmutable::now('UTC');

        return array_values(array_filter(
            $candidates,
            fn (array $slot): bool => $slot['start_at']->greaterThan($now) && ! $this->overlaps($slot, $busy),
        ));
    }

    /**
     * Determine whether another appointment already takes an instant.
     *
     * It separates a slot that somebody else booked, which is a conflict, from
     * a time that the seller never offered, which is an invalid value.
     */
    public function isBooked(
        Seller $seller,
        CarbonImmutable $instant,
        ?AppointmentType $type = null,
        ?string $vehicleId = null,
        ?string $excludeAppointmentId = null,
    ): bool {
        return Appointment::whereIn('status', $this->blockingStatuses())
            ->where('start_at', '<=', $instant)
            ->where('end_at', '>', $instant)
            ->when($excludeAppointmentId !== null, fn ($query) => $query->where('id', '!=', $excludeAppointmentId))
            ->where(function ($query) use ($seller, $type, $vehicleId): void {
                $query->where('seller_id', $seller->getKey());

                if ($type === AppointmentType::TestDrive && $vehicleId !== null) {
                    $query->orWhere(fn ($testDrives) => $testDrives
                        ->where('vehicle_id', $vehicleId)
                        ->where('appointment_type', AppointmentType::TestDrive->value));
                }
            })
            ->exists();
    }

    /**
     * @param  Collection<int, SellerAvailability>  $intervals
     * @return list<array{start_at: CarbonImmutable, end_at: CarbonImmutable}>
     */
    private function generateCandidates(Collection $intervals, CarbonImmutable $localDate, DateTimeZone $timezone): array
    {
        $candidates = [];
        $date = $localDate->format('Y-m-d');

        foreach ($intervals as $interval) {
            $duration = (int) $interval->slot_duration_minutes;

            if ($duration <= 0) {
                continue;
            }

            // The interval is walked as a naive wall clock time so that the
            // conversion to an instant happens once per slot.
            $start = CarbonImmutable::parse($date.' '.$interval->start_time, 'UTC');
            $end = CarbonImmutable::parse($date.' '.$interval->end_time, 'UTC');

            for ($cursor = $start; $cursor->addMinutes($duration)->lessThanOrEqualTo($end); $cursor = $cursor->addMinutes($duration)) {
                $startAt = LocalTime::toUtc($timezone, $cursor->format('Y-m-d H:i:s'));

                // The end is derived from the start so that the duration stays
                // exact when the clock changes inside the slot.
                if ($startAt !== null) {
                    $candidates[] = ['start_at' => $startAt, 'end_at' => $startAt->addMinutes($duration)];
                }
            }
        }

        usort($candidates, fn (array $first, array $second): int => $first['start_at'] <=> $second['start_at']);

        return $candidates;
    }

    /**
     * @return list<array{start_at: CarbonImmutable, end_at: CarbonImmutable}>
     */
    private function busyRanges(
        Seller $seller,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        ?AppointmentType $type,
        ?string $vehicleId,
        ?string $excludeAppointmentId,
    ): array {
        $blocking = $this->blockingStatuses();

        $appointments = Appointment::where('seller_id', $seller->getKey())
            ->whereIn('status', $blocking)
            ->where('start_at', '<', $rangeEnd)
            ->where('end_at', '>', $rangeStart)
            ->when($excludeAppointmentId !== null, fn ($query) => $query->where('id', '!=', $excludeAppointmentId))
            ->get(['start_at', 'end_at']);

        $exceptions = SellerAvailabilityException::where('seller_id', $seller->getKey())
            ->where('start_at', '<', $rangeEnd)
            ->where('end_at', '>', $rangeStart)
            ->get(['start_at', 'end_at']);

        $ranges = $this->toRanges($appointments);

        if ($type === AppointmentType::TestDrive && $vehicleId !== null) {
            $vehicleAppointments = Appointment::where('vehicle_id', $vehicleId)
                ->where('appointment_type', AppointmentType::TestDrive->value)
                ->whereIn('status', $blocking)
                ->where('start_at', '<', $rangeEnd)
                ->where('end_at', '>', $rangeStart)
                ->when($excludeAppointmentId !== null, fn ($query) => $query->where('id', '!=', $excludeAppointmentId))
                ->get(['start_at', 'end_at']);

            $ranges = array_merge($ranges, $this->toRanges($vehicleAppointments));
        }

        return array_merge($ranges, $this->toRanges($exceptions));
    }

    /**
     * @param  Collection<int, Appointment>|Collection<int, SellerAvailabilityException>  $records
     * @return list<array{start_at: CarbonImmutable, end_at: CarbonImmutable}>
     */
    private function toRanges(Collection $records): array
    {
        return $records
            ->map(fn ($record): array => [
                'start_at' => CarbonImmutable::instance($record->start_at),
                'end_at' => CarbonImmutable::instance($record->end_at),
            ])
            ->all();
    }

    /**
     * @param  array{start_at: CarbonImmutable, end_at: CarbonImmutable}  $slot
     * @param  list<array{start_at: CarbonImmutable, end_at: CarbonImmutable}>  $busy
     */
    private function overlaps(array $slot, array $busy): bool
    {
        foreach ($busy as $range) {
            if ($slot['start_at']->lessThan($range['end_at']) && $slot['end_at']->greaterThan($range['start_at'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function blockingStatuses(): array
    {
        return array_map(
            fn (AppointmentStatus $status): string => $status->value,
            array_filter(AppointmentStatus::cases(), fn (AppointmentStatus $status): bool => $status->blocksAvailability()),
        );
    }
}
