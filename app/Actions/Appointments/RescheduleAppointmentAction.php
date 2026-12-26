<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentRescheduled;
use App\Models\Appointment;
use App\Models\User;
use App\Support\PublicSeller;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RescheduleAppointmentAction
{
    public function __construct(
        private readonly GetAvailableAppointmentSlotsAction $availableSlots,
        private readonly ApplyAppointmentStatusAction $applyStatus,
    ) {}

    /**
     * Move an appointment to another free slot of the same seller.
     *
     * The appointment keeps its identity and its history, so the previous
     * slot is released and the new one is blocked by the same row. The
     * confirmation is cleared because the new time has to be confirmed again.
     */
    public function execute(Appointment $appointment, User $actor, string $startAt, ?string $sellerNotes = null): Appointment
    {
        return DB::transaction(function () use ($appointment, $actor, $startAt, $sellerNotes): Appointment {
            $locked = Appointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            $seller = $locked->seller()->with('dealership')->firstOrFail();

            $requested = CarbonImmutable::parse($startAt)->setTimezone('UTC');
            $timezone = new DateTimeZone(PublicSeller::timezoneOf($seller));
            $localDate = $requested->setTimezone($timezone)->startOfDay();

            $slot = null;

            foreach ($this->availableSlots->execute(
                $seller,
                $localDate,
                $locked->appointment_type,
                $locked->vehicle_id,
                $locked->getKey(),
            ) as $candidate) {
                if ($candidate['start_at']->equalTo($requested)) {
                    $slot = $candidate;
                    break;
                }
            }

            if ($slot === null) {
                if ($this->availableSlots->isBooked($seller, $requested, $locked->appointment_type, $locked->vehicle_id, $locked->getKey())) {
                    throw new ConflictHttpException('The requested time slot is no longer available.');
                }

                throw ValidationException::withMessages([
                    'start_at' => ['The requested time slot is not available.'],
                ]);
            }

            $updated = $this->applyStatus->execute(
                $locked,
                AppointmentStatus::Rescheduled,
                $actor,
                [
                    'start_at' => $slot['start_at'],
                    'end_at' => $slot['end_at'],
                    'confirmed_at' => null,
                    'seller_notes' => $sellerNotes ?? $locked->seller_notes,
                ],
                'Rescheduled from '.$locked->start_at->toIso8601String().' to '.$slot['start_at']->toIso8601String().'.',
            );

            event(new AppointmentRescheduled($updated));

            return $updated;
        });
    }
}
