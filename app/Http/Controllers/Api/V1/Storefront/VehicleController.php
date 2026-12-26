<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\VehicleIndexRequest;
use App\Http\Resources\PublicVehicleResource;
use App\Models\Vehicle;
use App\Queries\VehicleCatalogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VehicleController extends Controller
{
    /**
     * Relations loaded for a single vehicle of the public catalog.
     *
     * @var list<string>
     */
    private const RELATIONS = ['vehicleModel.brand', 'trim', 'images', 'features', 'seller', 'dealership'];

    public function index(VehicleIndexRequest $request): AnonymousResourceCollection
    {
        $query = new VehicleCatalogQuery($request->filters(), true);

        return PublicVehicleResource::collection($query->paginate($request->perPage()));
    }

    public function show(string $slug): JsonResponse
    {
        $vehicle = Vehicle::published()
            ->with(self::RELATIONS)
            ->where('slug', $slug)
            ->firstOrFail();

        return response()->json([
            'data' => (new PublicVehicleResource($vehicle))->resolve(),
            'message' => 'Vehicle retrieved successfully.',
        ]);
    }
}
