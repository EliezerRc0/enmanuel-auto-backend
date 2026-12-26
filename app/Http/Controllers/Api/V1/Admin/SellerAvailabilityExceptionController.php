<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSellerAvailabilityExceptionRequest;
use App\Http\Resources\SellerAvailabilityExceptionResource;
use App\Models\Seller;
use App\Models\SellerAvailabilityException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SellerAvailabilityExceptionController extends Controller
{
    public function index(Seller $seller): AnonymousResourceCollection
    {
        Gate::authorize('manageSchedule', $seller);

        return SellerAvailabilityExceptionResource::collection(
            $seller->availabilityExceptions()->orderBy('start_at')->get()
        );
    }

    public function store(SaveSellerAvailabilityExceptionRequest $request, Seller $seller): JsonResponse
    {
        Gate::authorize('manageSchedule', $seller);

        $exception = $seller->availabilityExceptions()->create($request->validated());

        return response()->json([
            'data' => (new SellerAvailabilityExceptionResource($exception))->resolve(),
            'message' => 'Availability exception created successfully.',
        ], 201);
    }

    public function destroy(Seller $seller, string $exceptionId): JsonResponse
    {
        Gate::authorize('manageSchedule', $seller);

        SellerAvailabilityException::where('seller_id', $seller->getKey())
            ->whereKey($exceptionId)
            ->firstOrFail()
            ->delete();

        return response()->json(['data' => null, 'message' => 'Availability exception deleted successfully.']);
    }
}
