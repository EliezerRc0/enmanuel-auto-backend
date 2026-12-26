<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\User;
use App\Models\Vehicle;
use App\Support\AccessScope;
use App\Support\Slug;
use App\Support\VehicleConsistency;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class CreateVehicleAction
{
    public function __construct(private readonly AccessScope $scope) {}

    /**
     * Create a vehicle owned by a seller inside the seller dealership.
     *
     * The dealership is derived from the seller and is never accepted from the
     * payload. A new vehicle always starts as a draft and unpublished: the
     * status and the publication are changed through their own operations so
     * that every transition is explicit.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $actor, array $data): Vehicle
    {
        return DB::transaction(function () use ($actor, $data): Vehicle {
            $seller = $this->scope->resolveSeller($actor, $data['seller_id'] ?? null);
            $featureIds = Arr::pull($data, 'feature_ids', []);

            $vehicle = new Vehicle;
            $vehicle->fill(Arr::except($data, [
                'seller_id', 'dealership_id', 'slug', 'status', 'is_published', 'published_at',
            ]));
            $vehicle->seller_id = $seller->id;
            $vehicle->dealership_id = $seller->dealership_id;
            $vehicle->vin = Slug::vin($data['vin']);
            $vehicle->stock_number = Slug::stockNumber($data['stock_number']);
            $vehicle->slug = Slug::uniqueFor(
                'vehicles',
                'slug',
                $data['slug'] ?? $this->slugBase($vehicle),
            );

            VehicleConsistency::assertTrimMatchesModel($vehicle);
            VehicleConsistency::assertIdentifiersAvailable($vehicle);

            $vehicle->save();
            $vehicle->features()->sync($featureIds);

            return $vehicle;
        });
    }

    private function slugBase(Vehicle $vehicle): string
    {
        $vehicle->loadMissing(['vehicleModel.brand', 'trim']);

        return implode(' ', array_filter([
            (string) $vehicle->year,
            $vehicle->vehicleModel?->brand?->name,
            $vehicle->vehicleModel?->name,
            $vehicle->trim?->name,
        ]));
    }
}
