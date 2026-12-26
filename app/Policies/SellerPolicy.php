<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Seller;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;

class SellerPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canManageStaff($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Seller $seller): Response
    {
        $allowed = $this->viewAny($user) && ($user->role->name === UserRole::SuperAdmin || $seller->dealership_id === $user->dealership_id);

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Seller $seller): Response
    {
        return $this->view($user, $seller);
    }

    public function delete(User $user, Seller $seller): Response
    {
        return $this->view($user, $seller);
    }

    /**
     * Determine whether the user can manage the availability of the seller.
     *
     * A seller manages their own schedule, an administrator the schedule of the
     * sellers of their dealership and a super administrator any schedule. A
     * seller outside the scope is reported as missing.
     */
    public function manageSchedule(User $user, Seller $seller): Response
    {
        $allowed = $this->scope->canAccess($user) && match ($user->role->name) {
            UserRole::SuperAdmin => true,
            UserRole::Admin => $seller->dealership_id === $user->dealership_id,
            UserRole::Seller => $user->seller?->is($seller) === true,
            UserRole::Collaborator => false,
        };

        return $allowed ? Response::allow() : Response::denyAsNotFound();
    }
}
