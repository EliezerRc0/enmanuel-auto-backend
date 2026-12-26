<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Authorization for the vehicle catalogs.
 *
 * Brands, models, trims and features are shared by every dealership, so only a
 * super administrator can change them. Every active member of the staff can
 * read them because they are needed to register a vehicle.
 */
class CatalogPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canAccess($user);
    }

    public function view(User $user, Model $catalog): bool
    {
        return $this->scope->canAccess($user);
    }

    public function create(User $user): bool
    {
        return $this->scope->canAccess($user) && $user->role->name === UserRole::SuperAdmin;
    }

    public function update(User $user, Model $catalog): bool
    {
        return $this->create($user);
    }
}
