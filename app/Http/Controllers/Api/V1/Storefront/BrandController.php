<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\VehicleModelResource;
use App\Models\Brand;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BrandController extends Controller
{
    /**
     * List the active brands.
     *
     * The catalog of brands is small and bounded, so it is returned in full
     * instead of being paginated.
     */
    public function index(): AnonymousResourceCollection
    {
        return BrandResource::collection(
            Brand::where('is_active', true)->orderBy('name')->orderBy('id')->get()
        );
    }

    /**
     * List the active models of an active brand.
     */
    public function models(int $brandId): AnonymousResourceCollection
    {
        $brand = Brand::where('is_active', true)->findOrFail($brandId);

        return VehicleModelResource::collection(
            $brand->models()->where('is_active', true)->orderBy('name')->orderBy('id')->get()
        );
    }
}
