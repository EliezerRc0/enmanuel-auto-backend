<?php

declare(strict_types=1);

namespace App\Actions\Appointments;

use App\Actions\Customers\FindOrCreateCustomerAction;
use App\Actions\Leads\UpdateLeadStatusAction;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\LeadStatus;
use App\Enums\VehicleStatus;
use App\Events\AppointmentScheduled;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\Vehicle;
use App\Support\PublicSeller;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ScheduleAppointmentAction
{
    public function __construct(
        private readonly FindOrCreateCustomerAction $findOrCreateCustomer,
        private readonly GetAvailableAppointmentSlotsAction $availableSlots,
        private readonly ExpirePendingAppointmentsAction $expirePending,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    /**
     * Book an appointment for a visitor without an account.
     *
     * The slot is recomputed on the server: the requested start time has to
     * match one of the free slots of the seller, so the client cannot book an
     * arbitrary range. The exclusion constraints of the database remain the
     * final guarantee when two requests race for the same slot.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Appointment
    {
        return DB::transaction(function () use ($data): Appointment {
            $seller = $this->resolvePublicSeller($data['seller_id']);
            $this->expirePending->execute($seller);

            $type = AppointmentType::from($data['appointment_type']);
            $vehicle = $this->resolveVehicle($seller, $data['vehicle_id'] ?? null, $type);
            $slot = $this->resolveSlot($seller, $type, $data['start_at'], $vehicle?->getKey());

            $customer = $this->findOrCreateCustomer->execute($data);
            $lead = $this->resolveLead($data['lead_id'] ?? null, $customer, $seller);

            $appointment = Appointment::create([
                'customer_id' => $customer->getKey(),
                'seller_id' => $seller->getKey(),
                'vehicle_id' => $vehicle?->getKey(),
                'lead_id' => $lead?->getKey(),
                'dealership_id' => $seller->dealership_id,
                'appointment_type' => $type->value,
                'start_at' => $slot['start_at'],
                'end_at' => $slot['end_at'],
                'status' => AppointmentStatus::Pending->value,
                'customer_notes' => $data['customer_notes'] ?? null,
            ]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->getKey(),
                'previous_status' => null,
                'new_status' => AppointmentStatus::Pending->value,
                'changed_by_user_id' => null,
                'notes' => 'Created from the public booking form.',
            ]);

            if ($lead !== null && $lead->status->canTransitionTo(LeadStatus::AppointmentScheduled)) {
                $this->updateLeadStatus->execute($lead, LeadStatus::AppointmentScheduled);
            }

            event(new AppointmentScheduled($appointment));

            return $appointment;
        });
    }

    private function resolvePublicSeller(string $sellerId): Seller
    {
        $seller = PublicSeller::withDealership()->whereKey($sellerId)->lockForUpdate()->first();

        if ($seller === null) {
            throw ValidationException::withMessages([
                'seller_id' => ['The selected seller is not available.'],
            ]);
        }

        return $seller;
    }

    private function resolveVehicle(Seller $seller, ?string $vehicleId, AppointmentType $type): ?Vehicle
    {
        if ($vehicleId === null) {
            if ($type === AppointmentType::TestDrive) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['A vehicle is required for a test drive.'],
                ]);
            }

            return null;
        }

        $vehicle = Vehicle::whereKey($vehicleId)->where('seller_id', $seller->getKey())->first();

        if ($vehicle === null) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['The selected vehicle does not belong to this seller.'],
            ]);
        }

        if (! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)) {
            throw ValidationException::withMessages([
                'vehicle_id' => ['The selected vehicle is not available for appointments.'],
            ]);
        }

        return $vehicle;
    }

    /**
     * @return array{start_at: CarbonImmutable, end_at: CarbonImmutable}
     */
    private function resolveSlot(Seller $seller, AppointmentType $type, string $startAt, ?string $vehicleId): array
    {
        $requested = CarbonImmutable::parse($startAt)->setTimezone('UTC');
        $timezone = new DateTimeZone(PublicSeller::timezoneOf($seller));
        $localDate = $requested->setTimezone($timezone)->startOfDay();

        foreach ($this->availableSlots->execute($seller, $localDate, $type, $vehicleId) as $slot) {
            if ($slot['start_at']->equalTo($requested)) {
                return $slot;
            }
        }

        if ($this->availableSlots->isBooked($seller, $requested, $type, $vehicleId)) {
            throw new ConflictHttpException('The requested time slot is no longer available.');
        }

        throw ValidationException::withMessages([
            'start_at' => ['The requested time slot is not available.'],
        ]);
    }

    private function resolveLead(?string $leadId, Customer $customer, Seller $seller): ?Lead
    {
        if ($leadId === null) {
            return null;
        }

        $lead = Lead::whereKey($leadId)
            ->where('seller_id', $seller->getKey())
            ->where('customer_id', $customer->getKey())
            ->first();

        if ($lead === null) {
            throw ValidationException::withMessages([
                'lead_id' => ['The selected lead does not belong to this customer and seller.'],
            ]);
        }

        return $lead;
    }
}
