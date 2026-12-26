<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApplyAppointmentStatusAction
{
    /**
     * Move an appointment to another status and record the transition.
     *
     * The row is locked so that two concurrent transitions are applied in
     * order, and the history entry is written in the same transaction as the
     * change. Extra attributes, such as the confirmation time, the
     * cancellation reason or a new time range, are saved with the transition.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function execute(
        Appointment $appointment,
        AppointmentStatus $next,
        ?User $actor,
        array $attributes = [],
        ?string $notes = null,
    ): Appointment {
        return DB::transaction(function () use ($appointment, $next, $actor, $attributes, $notes): Appointment {
            $locked = Appointment::whereKey($appointment->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if (! $current->canTransitionTo($next)) {
                throw ValidationException::withMessages([
                    'status' => ["The appointment cannot move from {$current->value} to {$next->value}."],
                ]);
            }

            $locked->fill($attributes);
            $locked->status = $next;
            $locked->save();

            AppointmentStatusHistory::create([
                'appointment_id' => $locked->getKey(),
                'previous_status' => $current->value,
                'new_status' => $next->value,
                'changed_by_user_id' => $actor?->getKey(),
                'notes' => $notes,
            ]);

            return $locked;
        });
    }
}
