<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\VehicleIndexRequest;
use App\Http\Resources\PublicSellerResource;
use App\Http\Resources\PublicVehicleResource;
use App\Models\Seller;
use App\Queries\VehicleCatalogQuery;
use App\Support\PublicSeller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SellerController extends Controller
{
    public function show(string $slug): JsonResponse
    {
        $seller = $this->publicSeller($slug)->load('dealership');

        return response()->json([
            'data' => (new PublicSellerResource($seller))->resolve(),
            'message' => 'Seller retrieved successfully.',
        ]);
    }

    /**
     * List the published vehicles of a seller.
     */
    public function vehicles(VehicleIndexRequest $request, string $slug): AnonymousResourceCollection
    {
        $seller = $this->publicSeller($slug);

        $query = (new VehicleCatalogQuery($request->filters(), true))->build();
        $query->where('vehicles.seller_id', $seller->getKey());

        return PublicVehicleResource::collection($query->paginate($request->perPage()));
    }

    /**
     * Resolve a seller that can receive public traffic.
     *
     * A seller is public when the profile, the user account and the dealership
     * are active, so that a lead or an appointment is never created for a
     * seller that cannot attend it.
     */
    private function publicSeller(string $slug): Seller
    {
        return PublicSeller::bySlug($slug);
    }
}
