<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Inventory\ChangeVehicleStatusAction;
use App\Actions\Inventory\PublishVehicleAction;
use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Vehicle\ChangeVehicleStatusRequest;
use App\Http\Requests\Admin\Vehicle\PublishVehicleRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;

class VehicleStatusController extends Controller
{
    public function update(ChangeVehicleStatusRequest $request, Vehicle $vehicle, ChangeVehicleStatusAction $action): JsonResponse
    {
        $updated = $action->execute($vehicle, VehicleStatus::from($request->validated('status')));

        return response()->json([
            'data' => (new VehicleResource($updated->load(['vehicleModel.brand', 'trim', 'images', 'features', 'seller', 'dealership'])))->resolve(),
            'message' => 'Vehicle status updated successfully.',
        ]);
    }

    public function publish(PublishVehicleRequest $request, Vehicle $vehicle, PublishVehicleAction $action): JsonResponse
    {
        $updated = $action->execute($vehicle, (bool) $request->validated('is_published'));

        return response()->json([
            'data' => (new VehicleResource($updated->load(['vehicleModel.brand', 'trim', 'images', 'features', 'seller', 'dealership'])))->resolve(),
            'message' => $updated->is_published ? 'Vehicle published successfully.' : 'Vehicle unpublished successfully.',
        ]);
    }
}
