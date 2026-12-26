<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class SellerOwnedPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canAccess($user);
    }

    public function create(User $user): bool
    {
        return $this->scope->canAccess($user);
    }

    public function view(User $user, Model $model): Response
    {
        $visible = $this->scope->sellerOwned($model->newQuery(), $user)->whereKey($model->getKey())->exists();

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Model $model): Response
    {
        return $this->view($user, $model);
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->view($user, $model);
    }
}
