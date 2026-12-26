<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pending Appointment Expiration
    |--------------------------------------------------------------------------
    |
    | A pending appointment blocks the slot of the seller until it is confirmed
    | or expires. A request expires when it was created more than this many
    | minutes ago, or when its start time has already passed. The policy is
    | applied by the scheduler and again inside the booking transaction.
    |
    */

    'pending_ttl_minutes' => (int) env('APPOINTMENTS_PENDING_TTL_MINUTES', 1440),

    /*
    |--------------------------------------------------------------------------
    | Appointment Reminders
    |--------------------------------------------------------------------------
    |
    | The scheduler reminds the confirmed appointments that start inside this
    | window. A reminder is sent once per appointment and day, so a retried run
    | of the command does not duplicate it.
    |
    */

    'reminder_lead_minutes' => (int) env('APPOINTMENTS_REMINDER_LEAD_MINUTES', 1440),

];
