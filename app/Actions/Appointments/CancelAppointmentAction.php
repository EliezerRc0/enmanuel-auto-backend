<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentCancelled;
use App\Models\Appointment;
use App\Models\User;

final class CancelAppointmentAction
{
    public function __construct(private readonly ApplyAppointmentStatusAction $applyStatus) {}

    public function execute(Appointment $appointment, User $actor, string $reason, ?string $sellerNotes = null): Appointment
    {
        $attributes = ['cancellation_reason' => $reason];

        if ($sellerNotes !== null) {
            $attributes['seller_notes'] = $sellerNotes;
        }

        $updated = $this->applyStatus->execute(
            $appointment,
            AppointmentStatus::Cancelled,
            $actor,
            $attributes,
            $reason,
        );

        event(new AppointmentCancelled($updated));

        return $updated;
    }
}
