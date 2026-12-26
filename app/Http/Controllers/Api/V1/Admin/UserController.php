<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);
        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        return UserResource::collection($scope->staff(User::query(), $request->user())->with('role')->orderBy('id')->paginate($perPage));
    }

    public function store(SaveUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $role = Role::where('name', $data['role'])->firstOrFail();
        $dealershipId = $actor->role->name === UserRole::Admin ? $actor->dealership_id : ($data['dealership_id'] ?? null);
        if (in_array($role->name, [UserRole::Admin, UserRole::Collaborator], true) && $dealershipId === null) {
            throw ValidationException::withMessages(['dealership_id' => ['A dealership is required for this role.']]);
        }

        unset($data['role']);
        $data['role_id'] = $role->id;
        $data['dealership_id'] = $dealershipId;
        $user = User::create($data)->fresh('role');

        return response()->json(['data' => (new UserResource($user))->resolve(), 'message' => 'User created successfully.'], 201);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return response()->json(['data' => (new UserResource($user->load('role')))->resolve(), 'message' => 'User retrieved successfully.']);
    }

    public function update(SaveUserRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();
        $role = isset($data['role']) ? Role::where('name', $data['role'])->firstOrFail() : $user->role;
        $dealershipId = array_key_exists('dealership_id', $data) ? $data['dealership_id'] : $user->dealership_id;
        if (in_array($role->name, [UserRole::Admin, UserRole::Collaborator], true) && $dealershipId === null) {
            throw ValidationException::withMessages(['dealership_id' => ['A dealership is required for this role.']]);
        }
        $seller = $user->seller()->withTrashed()->first();
        if ($seller && ($role->name !== UserRole::Seller || ($dealershipId !== null && $dealershipId !== $seller->dealership_id))) {
            throw ValidationException::withMessages(['role' => ['The user has a seller profile that conflicts with this assignment.']]);
        }
        if ($user->role->name === UserRole::Collaborator
            && ($role->name !== UserRole::Collaborator || $dealershipId !== $user->dealership_id)
            && Lead::withTrashed()->where('collaborator_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['role' => ['El colaborador ya tiene referidos atribuidos.']]);
        }

        unset($data['role']);
        $data['role_id'] = $role->id;
        DB::transaction(function () use ($user, $data): void {
            $user->update($data);
            if (array_key_exists('password', $data) || (array_key_exists('is_active', $data) && ! $data['is_active'])) {
                $user->tokens()->delete();
            }
        });

        return response()->json(['data' => (new UserResource($user->fresh('role')))->resolve(), 'message' => 'User updated successfully.']);
    }

    public function destroy(User $user): JsonResponse
    {
        Gate::authorize('delete', $user);
        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->seller?->update(['is_active' => false]);
            $user->delete();
        });

        return response()->json(['data' => null, 'message' => 'User deleted successfully.']);
    }
}
