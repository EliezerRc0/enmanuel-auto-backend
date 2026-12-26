<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\SaveVehicleTrimRequest;
use App\Http\Resources\VehicleTrimResource;
use App\Models\VehicleTrim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehicleTrimController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', VehicleTrim::class);

        $modelId = (int) $request->query('vehicle_model_id');

        return VehicleTrimResource::collection(
            VehicleTrim::when($modelId > 0, fn ($trims) => $trims->where('vehicle_model_id', $modelId))
                ->orderBy('vehicle_model_id')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
        );
    }

    public function store(SaveVehicleTrimRequest $request): JsonResponse
    {
        $trim = VehicleTrim::create($request->validated());

        return response()->json([
            'data' => (new VehicleTrimResource($trim))->resolve(),
            'message' => 'Vehicle trim created successfully.',
        ], 201);
    }

    public function show(VehicleTrim $vehicleTrim): JsonResponse
    {
        Gate::authorize('view', $vehicleTrim);

        return response()->json([
            'data' => (new VehicleTrimResource($vehicleTrim))->resolve(),
            'message' => 'Vehicle trim retrieved successfully.',
        ]);
    }

    public function update(SaveVehicleTrimRequest $request, VehicleTrim $vehicleTrim): JsonResponse
    {
        $vehicleTrim->update($request->validated());

        return response()->json([
            'data' => (new VehicleTrimResource($vehicleTrim->fresh()))->resolve(),
            'message' => 'Vehicle trim updated successfully.',
        ]);
    }
}
