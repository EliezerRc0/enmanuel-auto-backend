<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSellerRequest;
use App\Http\Resources\SellerResource;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SellerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Seller::class);
        $query = Seller::query();
        if ($request->user()->role->name !== UserRole::SuperAdmin) {
            $query->where('dealership_id', $request->user()->dealership_id);
        }

        return SellerResource::collection($query->orderBy('id')->paginate(max(1, min((int) $request->query('per_page', 15), 100))));
    }

    public function store(SaveSellerRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $user = User::with('role')->findOrFail($data['user_id']);
        Gate::authorize('view', $user);
        $dealershipId = $actor->role->name === UserRole::Admin ? $actor->dealership_id : ($data['dealership_id'] ?? null);
        if ($dealershipId === null || $user->role->name !== UserRole::Seller || ($user->dealership_id !== null && $user->dealership_id !== $dealershipId)) {
            throw ValidationException::withMessages(['user_id' => ['The user and dealership must be compatible with a seller profile.']]);
        }
        $data['dealership_id'] = $dealershipId;
        $seller = Seller::create($data)->fresh();

        return response()->json(['data' => (new SellerResource($seller))->resolve(), 'message' => 'Seller created successfully.'], 201);
    }

    public function show(Seller $seller): JsonResponse
    {
        Gate::authorize('view', $seller);

        return response()->json(['data' => (new SellerResource($seller))->resolve(), 'message' => 'Seller retrieved successfully.']);
    }

    public function update(SaveSellerRequest $request, Seller $seller): JsonResponse
    {
        $seller->update($request->validated());

        return response()->json(['data' => (new SellerResource($seller->fresh()))->resolve(), 'message' => 'Seller updated successfully.']);
    }

    public function destroy(Seller $seller): JsonResponse
    {
        Gate::authorize('delete', $seller);
        $seller->delete();

        return response()->json(['data' => null, 'message' => 'Seller deleted successfully.']);
    }
}
