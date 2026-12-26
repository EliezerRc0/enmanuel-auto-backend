<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Appointment;
use Illuminate\Support\Facades\URL;

final class AppointmentStatusLink
{
    public static function path(Appointment $appointment): string
    {
        $signed = URL::temporarySignedRoute(
            'storefront.appointments.status',
            $appointment->end_at->copy()->addWeek(),
            ['appointment' => $appointment->id],
            absolute: false,
        );

        return str_replace(['/api/v1/appointments/', '/status?'], ['/citas/', '/estado?'], $signed);
    }
}
