<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Actions\Leads\CreateLeadAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreLeadRequest;
use App\Http\Resources\PublicLeadResource;
use Illuminate\Http\JsonResponse;

class LeadController extends Controller
{
    /**
     * Register the lead of a visitor without an account.
     */
    public function store(StoreLeadRequest $request, CreateLeadAction $action): JsonResponse
    {
        $lead = $action->execute($request->validated());

        return response()->json([
            'data' => (new PublicLeadResource($lead))->resolve(),
            'message' => 'Lead created successfully.',
        ], 201);
    }
}
