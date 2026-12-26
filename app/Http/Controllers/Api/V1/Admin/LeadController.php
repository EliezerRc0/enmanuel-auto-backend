<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Leads\UpdateLeadStatusAction;
use App\Enums\LeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateLeadRequest;
use App\Http\Requests\Admin\UpdateLeadStatusRequest;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class LeadController extends Controller
{
    /**
     * Relations loaded for a lead response.
     *
     * @var list<string>
     */
    private const RELATIONS = [
        'customer',
        'seller',
        'vehicle.vehicleModel.brand',
        'vehicle.trim',
        'vehicle.images',
    ];

    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Lead::class);

        $query = $scope->sellerOwned(Lead::query(), $request->user())
            ->with(self::RELATIONS)
            ->orderByDesc('created_at')
            ->orderBy('id');

        return LeadResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(Lead $lead): JsonResponse
    {
        Gate::authorize('view', $lead);

        return response()->json([
            'data' => (new LeadResource($lead->load(self::RELATIONS)))->resolve(),
            'message' => 'Lead retrieved successfully.',
        ]);
    }

    public function update(UpdateLeadRequest $request, Lead $lead): JsonResponse
    {
        $lead->update($request->validated());

        return response()->json([
            'data' => (new LeadResource($lead->fresh(self::RELATIONS)))->resolve(),
            'message' => 'Lead updated successfully.',
        ]);
    }

    public function status(UpdateLeadStatusRequest $request, Lead $lead, UpdateLeadStatusAction $action): JsonResponse
    {
        $updated = $action->execute($lead, LeadStatus::from($request->validated('status')));

        return response()->json([
            'data' => (new LeadResource($updated->load(self::RELATIONS)))->resolve(),
            'message' => 'Lead status updated successfully.',
        ]);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }
}
