<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\SaveVehicleFeatureRequest;
use App\Http\Resources\VehicleFeatureResource;
use App\Models\VehicleFeature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehicleFeatureController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', VehicleFeature::class);

        return VehicleFeatureResource::collection(
            VehicleFeature::orderBy('category')->orderBy('name')->orderBy('id')->get()
        );
    }

    public function store(SaveVehicleFeatureRequest $request): JsonResponse
    {
        $feature = VehicleFeature::create($request->validated());

        return response()->json([
            'data' => (new VehicleFeatureResource($feature))->resolve(),
            'message' => 'Vehicle feature created successfully.',
        ], 201);
    }

    public function show(VehicleFeature $vehicleFeature): JsonResponse
    {
        Gate::authorize('view', $vehicleFeature);

        return response()->json([
            'data' => (new VehicleFeatureResource($vehicleFeature))->resolve(),
            'message' => 'Vehicle feature retrieved successfully.',
        ]);
    }

    public function update(SaveVehicleFeatureRequest $request, VehicleFeature $vehicleFeature): JsonResponse
    {
        $vehicleFeature->update($request->validated());

        return response()->json([
            'data' => (new VehicleFeatureResource($vehicleFeature->fresh()))->resolve(),
            'message' => 'Vehicle feature updated successfully.',
        ]);
    }
}
