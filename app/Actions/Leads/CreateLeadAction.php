<?php

declare(strict_types=1);

namespace App\Actions\Leads;

use App\Actions\Customers\FindOrCreateCustomerAction;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Events\LeadCreated;
use App\Models\Lead;
use App\Models\Seller;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\PublicSeller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateLeadAction
{
    public function __construct(private readonly FindOrCreateCustomerAction $findOrCreateCustomer) {}

    /**
     * Register the lead of a visitor that did not create an account.
     *
     * The seller row is locked for the duration of the transaction so that two
     * submissions sent at the same time to the same seller cannot create two
     * customers for the same contact.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?User $collaborator = null): Lead
    {
        return DB::transaction(function () use ($data, $collaborator): Lead {
            if ($collaborator !== null) {
                $vehicle = Vehicle::published()->where('dealership_id', $collaborator->dealership_id)
                    ->whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
                $data['seller_id'] = $vehicle->seller_id;
            }

            $seller = $this->resolvePublicSeller($data['seller_id']);
            $customer = $this->findOrCreateCustomer->execute($data);

            if ($collaborator !== null && Lead::where('customer_id', $customer->id)
                ->where('vehicle_id', $data['vehicle_id'])->whereNotNull('collaborator_id')
                ->where('status', '!=', LeadStatus::Lost->value)->exists()) {
                throw ValidationException::withMessages(['vehicle_id' => ['Ya existe un referido activo para este contacto y vehículo.']]);
            }

            $lead = Lead::create([
                'customer_id' => $customer->getKey(),
                'seller_id' => $seller->getKey(),
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'source' => $collaborator !== null ? LeadSource::Referral->value : ($data['source'] ?? LeadSource::Website->value),
                'collaborator_id' => $collaborator?->id,
                'referral_contact_authorized_at' => $collaborator !== null ? now() : null,
                'status' => LeadStatus::New->value,
                'message' => $data['message'] ?? null,
                'estimated_budget' => $data['estimated_budget'] ?? null,
                'financing_interested' => (bool) ($data['financing_interested'] ?? false),
                'has_trade_in' => (bool) ($data['has_trade_in'] ?? false),
            ]);

            event(new LeadCreated($lead));

            return $lead;
        });
    }

    /**
     * Resolve a seller that can receive public traffic.
     *
     * The lock is part of the same query, so the seller is validated and
     * reserved in one statement.
     */
    private function resolvePublicSeller(string $sellerId): Seller
    {
        $seller = PublicSeller::query()->whereKey($sellerId)->lockForUpdate()->first();

        if ($seller === null) {
            throw ValidationException::withMessages([
                'seller_id' => ['The selected seller is not available.'],
            ]);
        }

        return $seller;
    }
}
