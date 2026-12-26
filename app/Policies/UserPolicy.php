<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canManageStaff($user);
    }

    public function create(User $user): bool
    {
        return $this->scope->canManageStaff($user);
    }

    public function view(User $user, User $target): Response
    {
        return $this->scope->staff(User::query(), $user)->whereKey($target->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, User $target): Response
    {
        return $this->view($user, $target);
    }

    public function delete(User $user, User $target): Response
    {
        return $this->view($user, $target);
    }
}
