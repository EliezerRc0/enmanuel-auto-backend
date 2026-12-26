<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Notifications\AppointmentReminderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

class SendAppointmentReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remind the confirmed appointments that start inside the reminder window.';

    public function handle(): int
    {
        $window = (int) config('appointments.reminder_lead_minutes');

        $appointments = Appointment::where('status', AppointmentStatus::Confirmed->value)
            ->whereBetween('start_at', [now(), now()->addMinutes($window)])
            ->with('customer')
            ->get();

        $sent = 0;

        foreach ($appointments as $appointment) {
            $email = $appointment->customer?->email;

            if ($email === null) {
                continue;
            }

            // The key makes the command idempotent: a retried run does not
            // remind the same appointment twice.
            $key = 'appointment-reminder:'.$appointment->getKey().':'.$appointment->start_at->format('Y-m-d');

            if (! Cache::add($key, true, now()->addDays(2))) {
                continue;
            }

            Notification::route('mail', $email)->notify(new AppointmentReminderNotification($appointment));
            $sent++;
        }

        $this->info("{$sent} appointment reminders sent.");

        return self::SUCCESS;
    }
}
