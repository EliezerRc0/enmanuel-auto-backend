<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Inventory\CreateVehicleAction;
use App\Actions\Inventory\UpdateVehicleAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Vehicle\SaveVehicleRequest;
use App\Http\Requests\Admin\VehicleIndexRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Queries\VehicleCatalogQuery;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehicleController extends Controller
{
    /**
     * Relations loaded for a single vehicle response.
     *
     * @var list<string>
     */
    private const RELATIONS = ['vehicleModel.brand', 'trim', 'images', 'features', 'seller', 'dealership'];

    public function index(VehicleIndexRequest $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Vehicle::class);

        $query = (new VehicleCatalogQuery($request->filters(), false))->build();
        $scope->sellerOwned($query, $request->user());

        return VehicleResource::collection($query->paginate($request->perPage()));
    }

    public function store(SaveVehicleRequest $request, CreateVehicleAction $action): JsonResponse
    {
        $vehicle = $action->execute($request->user(), $request->validated());

        return response()->json([
            'data' => (new VehicleResource($vehicle->load(self::RELATIONS)))->resolve(),
            'message' => 'Vehicle created successfully.',
        ], 201);
    }

    public function show(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('view', $vehicle);

        return response()->json([
            'data' => (new VehicleResource($vehicle->load(self::RELATIONS)))->resolve(),
            'message' => 'Vehicle retrieved successfully.',
        ]);
    }

    public function update(SaveVehicleRequest $request, Vehicle $vehicle, UpdateVehicleAction $action): JsonResponse
    {
        $updated = $action->execute($vehicle, $request->validated());

        return response()->json([
            'data' => (new VehicleResource($updated->load(self::RELATIONS)))->resolve(),
            'message' => 'Vehicle updated successfully.',
        ]);
    }

    public function destroy(Vehicle $vehicle): JsonResponse
    {
        Gate::authorize('delete', $vehicle);

        if ($vehicle->sale()->exists()) {
            return response()->json([
                'message' => 'A vehicle with a registered sale cannot be deleted.',
            ], 409);
        }

        $vehicle->delete();

        return response()->json(['data' => null, 'message' => 'Vehicle deleted successfully.']);
    }
}
