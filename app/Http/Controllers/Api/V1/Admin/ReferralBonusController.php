<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CommissionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReferralBonusResource;
use App\Models\ReferralBonus;
use App\Models\Sale;
use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReferralBonusController extends Controller
{
    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        $sales = $this->eligibleSales($request, $scope);
        $bonuses = ReferralBonus::query()->whereIn('sale_id', $sales->select('sales.id'))->with('sale.lead.collaborator')
            ->latest()->orderByDesc('id')->paginate(max(1, min((int) $request->query('per_page', 15), 100)));

        return ReferralBonusResource::collection($bonuses);
    }

    public function store(Request $request, AccessScope $scope): ReferralBonusResource
    {
        $sales = $this->eligibleSales($request, $scope);
        $data = $request->validate(['sale_id' => ['required', 'uuid'], 'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99']]);

        $bonus = DB::transaction(function () use ($sales, $data): ReferralBonus {
            $sale = $sales->lockForUpdate()->findOrFail($data['sale_id']);
            if (ReferralBonus::where('sale_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['sale_id' => ['Esta venta ya tiene una bonificación de referido.']]);
            }

            return ReferralBonus::create(['sale_id' => $sale->id, 'amount' => $data['amount'], 'status' => CommissionStatus::Pending]);
        });

        return new ReferralBonusResource($bonus->load('sale.lead.collaborator'));
    }

    public function update(Request $request, AccessScope $scope, string $id): ReferralBonusResource
    {
        $sales = $this->eligibleSales($request, $scope);
        $data = $request->validate(['status' => ['required', Rule::enum(CommissionStatus::class)]]);
        $bonus = DB::transaction(function () use ($sales, $id, $data): ReferralBonus {
            $bonus = ReferralBonus::whereIn('sale_id', $sales->select('sales.id'))->lockForUpdate()->findOrFail($id);
            $next = CommissionStatus::from($data['status']);
            if (! $bonus->status->canTransitionTo($next)) {
                throw ValidationException::withMessages(['status' => ['Esta transición de bonificación no está permitida.']]);
            }
            $bonus->update(['status' => $next]);

            return $bonus;
        });

        return new ReferralBonusResource($bonus->load('sale.lead.collaborator'));
    }

    /** @return Builder<Sale> */
    private function eligibleSales(Request $request, AccessScope $scope): Builder
    {
        abort_unless($scope->canManageStaff($request->user()), 403);

        return $scope->sellerOwned(Sale::query(), $request->user())
            ->whereHas('lead', fn (Builder $lead) => $lead->whereNotNull('collaborator_id')->whereColumn('leads.vehicle_id', 'sales.vehicle_id'));
    }
}
