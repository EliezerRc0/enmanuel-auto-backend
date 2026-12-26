<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Sales\RegisterSaleAction;
use App\Actions\Sales\UpdateCommissionStatusAction;
use App\Enums\CommissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RegisterSaleRequest;
use App\Http\Requests\Admin\UpdateSaleCommissionRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class SaleController extends Controller
{
    /**
     * Relations loaded for a sale response.
     *
     * @var list<string>
     */
    private const RELATIONS = ['vehicle.vehicleModel.brand', 'vehicle.trim', 'vehicle.images', 'customer', 'seller', 'lead', 'referralBonus'];

    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Sale::class);

        $query = $scope->sellerOwned(Sale::query(), $request->user())
            ->with(self::RELATIONS)
            ->orderByDesc('sold_at')
            ->orderBy('id');

        return SaleResource::collection($query->paginate($this->perPage($request)));
    }

    public function store(RegisterSaleRequest $request, RegisterSaleAction $action): JsonResponse
    {
        $sale = $action->execute($request->user(), $request->validated());

        return response()->json([
            'data' => (new SaleResource($sale->load(self::RELATIONS)))->resolve(),
            'message' => 'Sale registered successfully.',
        ], 201);
    }

    public function show(Sale $sale): JsonResponse
    {
        Gate::authorize('view', $sale);

        return response()->json([
            'data' => (new SaleResource($sale->load(self::RELATIONS)))->resolve(),
            'message' => 'Sale retrieved successfully.',
        ]);
    }

    public function updateCommission(UpdateSaleCommissionRequest $request, Sale $sale, UpdateCommissionStatusAction $action): JsonResponse
    {
        $amounts = Arr::only($request->validated(), ['commission_amount', 'bonus_amount']);

        $updated = $action->execute(
            $sale,
            CommissionStatus::from($request->validated('commission_status')),
            $amounts,
        );

        return response()->json([
            'data' => (new SaleResource($updated->load(self::RELATIONS)))->resolve(),
            'message' => 'Sale commission updated successfully.',
        ]);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }
}
