<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\DealershipResource;
use App\Http\Resources\UserResource;
use App\Models\Dealership;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CollaboratorNetworkController extends Controller
{
    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        abort_unless($scope->canManageStaff($request->user()), 403);
        $query = $scope->staff(User::query(), $request->user())->with('role')
            ->whereHas('role', fn (Builder $roles) => $roles->where('name', UserRole::Collaborator->value))
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id');

        return UserResource::collection($query->paginate(max(1, min((int) $request->query('per_page', 15), 100))));
    }

    public function configure(Request $request, Dealership $dealership): DealershipResource
    {
        Gate::authorize('view', $dealership);
        $dealership->update($request->validate(['referrals_enabled' => ['required', 'boolean']]));

        return new DealershipResource($dealership);
    }
}
