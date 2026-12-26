<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Dealership;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;

class DealershipPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canManageStaff($user);
    }

    public function view(User $user, Dealership $dealership): Response
    {
        $allowed = $this->scope->canManageStaff($user)
            && ($user->role->name === UserRole::SuperAdmin || $user->dealership_id === $dealership->id);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $this->scope->canManageStaff($user) && $user->role->name === UserRole::SuperAdmin;
    }

    public function update(User $user, Dealership $dealership): Response
    {
        return $this->create($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function delete(User $user, Dealership $dealership): Response
    {
        return $this->update($user, $dealership);
    }
}
