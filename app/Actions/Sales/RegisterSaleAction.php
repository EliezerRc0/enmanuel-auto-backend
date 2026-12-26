<?php

declare(strict_types=1);

namespace App\Actions\Sales;

use App\Actions\Appointments\CancelAppointmentAction;
use App\Actions\Leads\UpdateLeadStatusAction;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\CommissionStatus;
use App\Enums\VehicleStatus;
use App\Events\SaleRegistered;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AccessScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RegisterSaleAction
{
    public function __construct(
        private readonly CancelAppointmentAction $cancelAppointment,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
        private readonly AccessScope $scope,
    ) {}

    /**
     * Register the sale of a vehicle and resolve everything that depends on it.
     *
     * The vehicle row is locked so that two sales cannot be registered for the
     * same vehicle at the same time. The sale, the new status of the vehicle,
     * the lead and the future appointments are written in one transaction: if
     * any of them fails, nothing is persisted.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data): Sale
    {
        return DB::transaction(function () use ($actor, $data): Sale {
            $vehicle = Vehicle::whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();

            if ($vehicle->sale()->exists()) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['This vehicle already has a sale.'],
                ]);
            }

            if (! in_array($vehicle->status, [VehicleStatus::Available, VehicleStatus::Reserved], true)) {
                throw ValidationException::withMessages([
                    'vehicle_id' => ['The vehicle is not available for sale.'],
                ]);
            }

            $seller = $vehicle->seller()->firstOrFail();
            $customer = $this->resolveCustomer($actor, $data['customer_id']);
            $lead = $this->resolveLead($data['lead_id'] ?? null, $customer, $seller, $vehicle);

            $sale = Sale::create([
                'vehicle_id' => $vehicle->getKey(),
                'customer_id' => $customer->getKey(),
                'seller_id' => $seller->getKey(),
                'lead_id' => $lead?->getKey(),
                'final_sale_price' => $data['final_sale_price'],
                'front_end_gross' => $data['front_end_gross'] ?? null,
                'back_end_gross' => $data['back_end_gross'] ?? null,
                'commission_amount' => $data['commission_amount'] ?? null,
                'bonus_amount' => $data['bonus_amount'] ?? null,
                'payment_type' => $data['payment_type'],
                'commission_status' => CommissionStatus::Pending->value,
                'sold_at' => $data['sold_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
            ]);

            $vehicle->update([
                'status' => VehicleStatus::Sold->value,
                'is_published' => false,
                'published_at' => null,
            ]);

            if ($lead !== null) {
                $this->updateLeadStatus->markWonFromSale($lead);
            }

            $this->resolveFutureAppointments($vehicle, $lead, $actor);

            event(new SaleRegistered($sale));

            return $sale;
        });
    }

    /**
     * Resolve a customer that the user is allowed to see.
     *
     * The sale makes the customer visible to its seller, so a customer outside
     * the scope is rejected with the same message as one that does not exist.
     */
    private function resolveCustomer(User $actor, string $customerId): Customer
    {
        $customer = $this->scope->customers(Customer::query(), $actor)->whereKey($customerId)->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => [__('validation.exists', ['attribute' => 'customer id'])],
            ]);
        }

        return $customer;
    }

    private function resolveLead(?string $leadId, Customer $customer, Seller $seller, Vehicle $vehicle): ?Lead
    {
        if ($leadId === null) {
            return null;
        }

        $lead = Lead::whereKey($leadId)
            ->where('seller_id', $seller->getKey())
            ->where('customer_id', $customer->getKey())
            ->lockForUpdate()
            ->first();

        if ($lead === null) {
            throw ValidationException::withMessages([
                'lead_id' => ['The selected lead does not belong to this customer and seller.'],
            ]);
        }
        if ($lead->collaborator_id !== null && $lead->vehicle_id !== $vehicle->id) {
            throw ValidationException::withMessages(['lead_id' => ['El referido pertenece a otro vehículo.']]);
        }

        return $lead;
    }

    /**
     * Cancel the future appointments that only made sense while the vehicle was
     * for sale.
     *
     * A test drive and a vehicle viewing of the sold vehicle are cancelled. A
     * financing consultation and a general consultation are kept, because they
     * remain useful after the sale.
     */
    private function resolveFutureAppointments(Vehicle $vehicle, ?Lead $lead, User $actor): void
    {
        $blocking = array_map(
            fn (AppointmentStatus $status): string => $status->value,
            array_filter(AppointmentStatus::cases(), fn (AppointmentStatus $status): bool => $status->blocksAvailability()),
        );

        $appointments = Appointment::whereIn('status', $blocking)
            ->where('start_at', '>', now())
            ->where(function ($query) use ($vehicle, $lead): void {
                $query->where('vehicle_id', $vehicle->getKey());

                if ($lead !== null) {
                    $query->orWhere('lead_id', $lead->getKey());
                }
            })
            ->lockForUpdate()
            ->get();

        foreach ($appointments as $appointment) {
            if (! in_array($appointment->appointment_type, [AppointmentType::TestDrive, AppointmentType::VehicleViewing], true)) {
                continue;
            }

            $this->cancelAppointment->execute($appointment, $actor, 'vehicle_sold');
        }
    }
}
