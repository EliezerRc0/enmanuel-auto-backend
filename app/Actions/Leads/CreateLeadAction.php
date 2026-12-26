<?php

declare(strict_types=1);

namespace App\Actions\Leads;

use App\Actions\Customers\FindOrCreateCustomerAction;
use App\Enums\LeadSource;
use App\Enums\LeadStatus;
use App\Events\LeadCreated;
use App\Models\Lead;
use App\Models\Seller;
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
    public function execute(array $data): Lead
    {
        return DB::transaction(function () use ($data): Lead {
            $seller = $this->resolvePublicSeller($data['seller_id']);
            $customer = $this->findOrCreateCustomer->execute($data);

            $lead = Lead::create([
                'customer_id' => $customer->getKey(),
                'seller_id' => $seller->getKey(),
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'source' => $data['source'] ?? LeadSource::Website->value,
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
