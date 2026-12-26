<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleTrimResource;
use App\Models\VehicleModel;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VehicleModelController extends Controller
{
    /**
     * List the trims of an active model.
     */
    public function trims(int $modelId): AnonymousResourceCollection
    {
        $model = VehicleModel::where('is_active', true)->findOrFail($modelId);

        return VehicleTrimResource::collection(
            $model->trims()->orderBy('name')->orderBy('id')->get()
        );
    }
}
