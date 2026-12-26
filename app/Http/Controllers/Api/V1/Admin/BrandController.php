<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Catalog\SaveBrandRequest;
use App\Http\Resources\BrandResource;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class BrandController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Brand::class);

        return BrandResource::collection(Brand::orderBy('name')->orderBy('id')->get());
    }

    public function store(SaveBrandRequest $request): JsonResponse
    {
        $brand = Brand::create($request->validated());

        return response()->json([
            'data' => (new BrandResource($brand))->resolve(),
            'message' => 'Brand created successfully.',
        ], 201);
    }

    public function show(Brand $brand): JsonResponse
    {
        Gate::authorize('view', $brand);

        return response()->json([
            'data' => (new BrandResource($brand->load('models')))->resolve(),
            'message' => 'Brand retrieved successfully.',
        ]);
    }

    public function update(SaveBrandRequest $request, Brand $brand): JsonResponse
    {
        $brand->update($request->validated());

        return response()->json([
            'data' => (new BrandResource($brand->fresh()))->resolve(),
            'message' => 'Brand updated successfully.',
        ]);
    }
}
