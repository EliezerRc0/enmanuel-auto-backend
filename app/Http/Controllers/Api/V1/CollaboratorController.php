<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Leads\CreateLeadAction;
use App\Enums\AppointmentStatus;
use App\Enums\CommissionStatus;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreReferralRequest;
use App\Http\Requests\Storefront\VehicleIndexRequest;
use App\Http\Resources\PublicVehicleResource;
use App\Http\Resources\ReferralBonusResource;
use App\Http\Resources\ReferralResource;
use App\Models\Lead;
use App\Models\ReferralBonus;
use App\Queries\VehicleCatalogQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CollaboratorController extends Controller
{
    public function overview(Request $request): array
    {
        $referrals = $this->ownReferrals($request);
        $earnings = $this->ownBonuses($request);

        return ['data' => [
            'referrals_enabled' => $request->user()->dealership->referrals_enabled,
            'active_referrals' => (clone $referrals)->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value])->count(),
            'approved_earnings' => $earnings->where('status', CommissionStatus::Approved->value)->sum('amount'),
            'recent_referrals' => ReferralResource::collection($referrals->with(ReferralResource::RELATIONS)->latest()->limit(3)->get()),
        ]];
    }

    public function inventory(VehicleIndexRequest $request): AnonymousResourceCollection
    {
        $query = (new VehicleCatalogQuery($request->filters(), true))->build();

        return PublicVehicleResource::collection($query->where('vehicles.dealership_id', $request->user()->dealership_id)->paginate($request->perPage()));
    }

    public function referrals(Request $request): AnonymousResourceCollection
    {
        return ReferralResource::collection($this->ownReferrals($request)->with(ReferralResource::RELATIONS)
            ->latest()->orderByDesc('id')->paginate($this->perPage($request)));
    }

    public function show(Request $request, string $id): ReferralResource
    {
        return new ReferralResource($this->ownReferrals($request)->with(ReferralResource::RELATIONS)->findOrFail($id));
    }

    public function store(StoreReferralRequest $request, CreateLeadAction $action): ReferralResource
    {
        $this->ensureProgramEnabled($request);

        return new ReferralResource($action->execute($request->validated(), $request->user())->load(ReferralResource::RELATIONS));
    }

    public function requestAppointment(Request $request, string $id): ReferralResource
    {
        $this->ensureProgramEnabled($request);
        $data = $request->validate(['preferred_appointment_at' => ['required', 'date', 'after:now']]);

        $referral = DB::transaction(function () use ($request, $id, $data): Lead {
            $lead = $this->ownReferrals($request)->lockForUpdate()->findOrFail($id);
            if (in_array($lead->status, [LeadStatus::Won, LeadStatus::Lost], true)
                || $lead->appointments()->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Rescheduled])->exists()) {
                throw ValidationException::withMessages(['preferred_appointment_at' => ['Este referido ya tiene una cita activa o está cerrado.']]);
            }
            $lead->update(['preferred_appointment_at' => CarbonImmutable::parse($data['preferred_appointment_at'])->utc()]);

            return $lead;
        });

        return new ReferralResource($referral->load(ReferralResource::RELATIONS));
    }

    public function earnings(Request $request): AnonymousResourceCollection
    {
        $query = $this->ownBonuses($request)->whereIn('status', [CommissionStatus::Approved->value, CommissionStatus::Paid->value])
            ->with('sale.lead')->latest()->orderByDesc('id');

        return ReferralBonusResource::collection($query->paginate($this->perPage($request)));
    }

    /** @return Builder<Lead> */
    private function ownReferrals(Request $request): Builder
    {
        return Lead::query()->where('collaborator_id', $request->user()->id);
    }

    /** @return Builder<ReferralBonus> */
    private function ownBonuses(Request $request): Builder
    {
        return ReferralBonus::query()->whereHas('sale.lead', fn (Builder $leads) => $leads->where('collaborator_id', $request->user()->id));
    }

    private function ensureProgramEnabled(Request $request): void
    {
        abort_unless($request->user()->dealership->referrals_enabled, 403, 'El concesionario pausó la recepción de referidos.');
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }
}
