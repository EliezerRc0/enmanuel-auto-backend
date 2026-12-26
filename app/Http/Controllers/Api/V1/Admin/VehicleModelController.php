<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\SaveVehicleModelRequest;
use App\Http\Resources\VehicleModelResource;
use App\Models\VehicleModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class VehicleModelController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', VehicleModel::class);

        $brandId = (int) $request->query('brand_id');

        return VehicleModelResource::collection(
            VehicleModel::with('brand')
                ->when($brandId > 0, fn ($models) => $models->where('brand_id', $brandId))
                ->orderBy('brand_id')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
        );
    }

    public function store(SaveVehicleModelRequest $request): JsonResponse
    {
        $model = VehicleModel::create($request->validated());

        return response()->json([
            'data' => (new VehicleModelResource($model->load('brand')))->resolve(),
            'message' => 'Vehicle model created successfully.',
        ], 201);
    }

    public function show(VehicleModel $vehicleModel): JsonResponse
    {
        Gate::authorize('view', $vehicleModel);

        return response()->json([
            'data' => (new VehicleModelResource($vehicleModel->load(['brand', 'trims'])))->resolve(),
            'message' => 'Vehicle model retrieved successfully.',
        ]);
    }

    public function update(SaveVehicleModelRequest $request, VehicleModel $vehicleModel): JsonResponse
    {
        $vehicleModel->update($request->validated());

        return response()->json([
            'data' => (new VehicleModelResource($vehicleModel->fresh('brand')))->resolve(),
            'message' => 'Vehicle model updated successfully.',
        ]);
    }
}
