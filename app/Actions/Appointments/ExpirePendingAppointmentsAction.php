<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Seller;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ExpirePendingAppointmentsAction
{
    /**
     * Cancel the pending appointments that exceeded their confirmation window.
     *
     * A request expires when it was created more than the configured number of
     * minutes ago, or when its start time has already passed. The operation is
     * idempotent because it only touches the appointments that are still
     * pending, and it can be limited to one seller when it runs inside a
     * booking transaction.
     *
     * @return int Number of appointments that expired.
     */
    public function execute(?Seller $seller = null, ?CarbonInterface $now = null): int
    {
        $now = $now === null ? CarbonImmutable::now('UTC') : CarbonImmutable::instance($now);
        $cutoff = $now->subMinutes((int) config('appointments.pending_ttl_minutes'));

        return DB::transaction(function () use ($seller, $now, $cutoff): int {
            $query = Appointment::where('status', AppointmentStatus::Pending->value)
                ->where(function ($appointments) use ($cutoff, $now): void {
                    $appointments->where('created_at', '<=', $cutoff)
                        ->orWhere('start_at', '<=', $now);
                })
                ->lockForUpdate();

            if ($seller !== null) {
                $query->where('seller_id', $seller->getKey());
            }

            $expired = $query->get();

            foreach ($expired as $appointment) {
                $appointment->update([
                    'status' => AppointmentStatus::Cancelled->value,
                    'cancellation_reason' => 'expired',
                ]);

                AppointmentStatusHistory::create([
                    'appointment_id' => $appointment->getKey(),
                    'previous_status' => AppointmentStatus::Pending->value,
                    'new_status' => AppointmentStatus::Cancelled->value,
                    'changed_by_user_id' => null,
                    'notes' => 'The request expired without confirmation.',
                ]);
            }

            return $expired->count();
        });
    }
}
