<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Inventory\ChangeVehiclePriceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Vehicle\ChangeVehiclePriceRequest;
use App\Http\Resources\VehiclePriceHistoryResource;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehiclePriceController extends Controller
{
    public function update(ChangeVehiclePriceRequest $request, Vehicle $vehicle, ChangeVehiclePriceAction $action): JsonResponse
    {
        $updated = $action->execute(
            $request->user(),
            $vehicle,
            (string) $request->validated('price'),
            $request->validated('reason'),
        );

        return response()->json([
            'data' => (new VehicleResource($updated->load(['vehicleModel.brand', 'trim', 'images', 'features', 'seller', 'dealership'])))->resolve(),
            'message' => 'Vehicle price updated successfully.',
        ]);
    }

    /**
     * List the price history of a vehicle.
     *
     * The history is only readable: entries are created by the price operation
     * and are never modified or removed through the API.
     */
    public function history(Request $request, Vehicle $vehicle): AnonymousResourceCollection
    {
        Gate::authorize('view', $vehicle);

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        $history = $vehicle->priceHistory()
            ->with('changedBy')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return VehiclePriceHistoryResource::collection($history);
    }
}
