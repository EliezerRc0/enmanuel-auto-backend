<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Appointments\ScheduleAppointmentAction;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReferralResource;
use App\Models\Lead;
use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferralController extends Controller
{
    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        $query = $this->visible($request, $scope)->with(ReferralResource::RELATIONS)->latest()->orderByDesc('id');

        return ReferralResource::collection($query->paginate(max(1, min((int) $request->query('per_page', 15), 100))));
    }

    public function show(Request $request, AccessScope $scope, string $id): ReferralResource
    {
        return new ReferralResource($this->visible($request, $scope)->with(ReferralResource::RELATIONS)->findOrFail($id));
    }

    public function book(Request $request, AccessScope $scope, ScheduleAppointmentAction $schedule, string $id): ReferralResource
    {
        $data = $request->validate(['start_at' => ['required', 'date', 'after:now']]);
        $referral = DB::transaction(function () use ($request, $scope, $schedule, $id, $data): Lead {
            $lead = $this->visible($request, $scope)->with('customer')->lockForUpdate()->findOrFail($id);
            if ($lead->preferred_appointment_at === null || $lead->vehicle_id === null || $lead->customer === null
                || in_array($lead->status, [LeadStatus::Won, LeadStatus::Lost], true)
                || $lead->appointments()->whereIn('status', [AppointmentStatus::Pending, AppointmentStatus::Confirmed, AppointmentStatus::Rescheduled])->exists()) {
                throw ValidationException::withMessages(['start_at' => ['El referido no tiene una solicitud pendiente que se pueda agendar.']]);
            }

            $schedule->execute([
                'seller_id' => $lead->seller_id,
                'vehicle_id' => $lead->vehicle_id,
                'lead_id' => $lead->id,
                'appointment_type' => AppointmentType::VehicleViewing->value,
                'start_at' => $data['start_at'],
                'first_name' => $lead->customer->first_name,
                'last_name' => $lead->customer->last_name,
                'email' => $lead->customer->email,
                'phone' => $lead->customer->phone,
            ]);
            $lead->update(['preferred_appointment_at' => null]);

            return $lead->refresh();
        });

        return new ReferralResource($referral->load(ReferralResource::RELATIONS));
    }

    /** @return Builder<Lead> */
    private function visible(Request $request, AccessScope $scope): Builder
    {
        abort_unless($scope->canManageStaff($request->user()), 403);

        return $scope->sellerOwned(Lead::query()->whereNotNull('collaborator_id'), $request->user());
    }
}
