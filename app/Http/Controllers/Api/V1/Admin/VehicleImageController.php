<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Inventory\DeleteVehicleImageAction;
use App\Actions\Inventory\ReorderVehicleImagesAction;
use App\Actions\Inventory\SetPrimaryVehicleImageAction;
use App\Actions\Inventory\UploadVehicleImageAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Vehicle\ReorderVehicleImagesRequest;
use App\Http\Requests\Admin\Vehicle\UploadVehicleImageRequest;
use App\Http\Resources\VehicleImageResource;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class VehicleImageController extends Controller
{
    public function store(UploadVehicleImageRequest $request, Vehicle $vehicle, UploadVehicleImageAction $action): JsonResponse
    {
        $image = $action->execute($vehicle, $request->file('image'), $request->validated('alt_text'));

        return response()->json([
            'data' => (new VehicleImageResource($image))->resolve(),
            'message' => 'Vehicle image uploaded successfully.',
        ], 201);
    }

    public function destroy(Vehicle $vehicle, string $imageId, DeleteVehicleImageAction $action): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        $action->execute($vehicle, $this->imageOf($vehicle, $imageId));

        return response()->json(['data' => null, 'message' => 'Vehicle image deleted successfully.']);
    }

    public function reorder(ReorderVehicleImagesRequest $request, Vehicle $vehicle, ReorderVehicleImagesAction $action): JsonResponse
    {
        $action->execute($vehicle, $request->validated('images'));

        return response()->json([
            'data' => VehicleImageResource::collection(
                $vehicle->images()->orderBy('display_order')->orderBy('id')->get()
            )->resolve(),
            'message' => 'Vehicle images reordered successfully.',
        ]);
    }

    public function setPrimary(Vehicle $vehicle, string $imageId, SetPrimaryVehicleImageAction $action): JsonResponse
    {
        Gate::authorize('update', $vehicle);

        $image = $action->execute($vehicle, $this->imageOf($vehicle, $imageId));

        return response()->json([
            'data' => (new VehicleImageResource($image))->resolve(),
            'message' => 'Primary vehicle image updated successfully.',
        ]);
    }

    /**
     * Resolve an image that belongs to the vehicle of the route.
     *
     * An image of another vehicle is reported as missing so that the endpoint
     * cannot be used to probe the identifiers of other inventories.
     */
    private function imageOf(Vehicle $vehicle, string $imageId): VehicleImage
    {
        return VehicleImage::where('vehicle_id', $vehicle->getKey())
            ->whereKey($imageId)
            ->firstOrFail();
    }
}
