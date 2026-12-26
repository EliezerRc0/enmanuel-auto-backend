<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Events\AppointmentConfirmed;
use App\Models\Appointment;
use App\Models\User;

final class ConfirmAppointmentAction
{
    public function __construct(private readonly ApplyAppointmentStatusAction $applyStatus) {}

    public function execute(Appointment $appointment, User $actor, ?string $sellerNotes = null): Appointment
    {
        $attributes = ['confirmed_at' => now()];

        if ($sellerNotes !== null) {
            $attributes['seller_notes'] = $sellerNotes;
        }

        $updated = $this->applyStatus->execute($appointment, AppointmentStatus::Confirmed, $actor, $attributes);

        event(new AppointmentConfirmed($updated));

        return $updated;
    }
}
