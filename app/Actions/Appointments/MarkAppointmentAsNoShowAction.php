<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;

final class MarkAppointmentAsNoShowAction
{
    public function __construct(private readonly ApplyAppointmentStatusAction $applyStatus) {}

    public function execute(Appointment $appointment, User $actor, ?string $sellerNotes = null): Appointment
    {
        $attributes = $sellerNotes === null ? [] : ['seller_notes' => $sellerNotes];

        return $this->applyStatus->execute($appointment, AppointmentStatus::NoShow, $actor, $attributes);
    }
}
