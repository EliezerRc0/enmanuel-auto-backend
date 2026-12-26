<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveDealershipRequest;
use App\Http\Resources\DealershipResource;
use App\Models\Dealership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class DealershipController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Dealership::class);
        $query = Dealership::query();
        if ($request->user()->role->name !== UserRole::SuperAdmin) {
            $query->whereKey($request->user()->dealership_id);
        }

        return DealershipResource::collection($query->orderBy('name')->paginate(max(1, min((int) $request->query('per_page', 15), 100))));
    }

    public function store(SaveDealershipRequest $request): JsonResponse
    {
        $dealership = Dealership::create($request->validated())->fresh();

        return response()->json(['data' => (new DealershipResource($dealership))->resolve(), 'message' => 'Dealership created successfully.'], 201);
    }

    public function show(Dealership $dealership): JsonResponse
    {
        Gate::authorize('view', $dealership);

        return response()->json(['data' => (new DealershipResource($dealership))->resolve(), 'message' => 'Dealership retrieved successfully.']);
    }

    public function update(SaveDealershipRequest $request, Dealership $dealership): JsonResponse
    {
        $dealership->update($request->validated());

        return response()->json(['data' => (new DealershipResource($dealership->fresh()))->resolve(), 'message' => 'Dealership updated successfully.']);
    }

    public function destroy(Dealership $dealership): JsonResponse
    {
        Gate::authorize('delete', $dealership);
        $dealership->delete();

        return response()->json(['data' => null, 'message' => 'Dealership deleted successfully.']);
    }
}
