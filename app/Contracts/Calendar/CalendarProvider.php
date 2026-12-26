<?php

declare(strict_types=1);

namespace App\Contracts\Calendar;

use App\Models\Appointment;

/**
 * Contract for an external calendar integration such as Google Calendar.
 *
 * The application ships without an implementation on purpose: no credential is
 * bundled with the repository, and a simulated provider would hide the real
 * failure modes of the integration and would report a synchronization that did
 * not happen. Bind a concrete implementation of this contract to enable the
 * synchronization, and the identifier it returns is stored in
 * `appointments.external_calendar_event_id`.
 */
interface CalendarProvider
{
    /**
     * Create the calendar event for an appointment and return its external id.
     */
    public function createEvent(Appointment $appointment): ?string;

    /**
     * Push the current state of an appointment to the calendar.
     */
    public function updateEvent(Appointment $appointment): void;

    /**
     * Remove the calendar event associated with an appointment.
     */
    public function deleteEvent(Appointment $appointment): void;
}
