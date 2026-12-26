<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSellerAvailabilityRequest;
use App\Http\Resources\SellerAvailabilityResource;
use App\Models\Seller;
use App\Models\SellerAvailability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SellerAvailabilityController extends Controller
{
    public function index(Seller $seller): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedule', $seller);

        return SellerAvailabilityResource::collection(
            $seller->availability()->orderBy('day_of_week')->orderBy('start_time')->get()
        );
    }

    public function store(SaveSellerAvailabilityRequest $request, Seller $seller): JsonResponse
    {
        Gate::authorize('manageSchedule', $seller);

        $availability = $seller->availability()->create($request->validated());

        return response()->json([
            'data' => (new SellerAvailabilityResource($availability))->resolve(),
            'message' => 'Availability interval created successfully.',
        ], 201);
    }

    public function update(SaveSellerAvailabilityRequest $request, Seller $seller, string $availabilityId): JsonResponse
    {
        Gate::authorize('manageSchedule', $seller);

        $availability = $this->intervalOf($seller, $availabilityId);
        $availability->update($request->validated());

        return response()->json([
            'data' => (new SellerAvailabilityResource($availability->fresh()))->resolve(),
            'message' => 'Availability interval updated successfully.',
        ]);
    }

    public function destroy(Seller $seller, string $availabilityId): JsonResponse
    {
        Gate::authorize('manageSchedule', $seller);

        $this->intervalOf($seller, $availabilityId)->delete();

        return response()->json(['data' => null, 'message' => 'Availability interval deleted successfully.']);
    }

    /**
     * Resolve an interval that belongs to the seller of the route.
     */
    private function intervalOf(Seller $seller, string $availabilityId): SellerAvailability
    {
        return SellerAvailability::where('seller_id', $seller->getKey())
            ->whereKey($availabilityId)
            ->firstOrFail();
    }
}
