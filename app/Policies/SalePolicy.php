<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Sale;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;

class SalePolicy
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

    public function view(User $user, Sale $sale): Response
    {
        $visible = $this->scope->sellerOwned(Sale::query(), $user)->whereKey($sale->getKey())->exists();

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can manage the commission of the sale.
     *
     * A seller earns the commission but does not set it: only an administrator
     * of the dealership and a super administrator can change its status or its
     * amounts.
     */
    public function updateCommission(User $user, Sale $sale): Response
    {
        if (! $this->scope->canAccess($user)) {
            return Response::denyAsNotFound();
        }

        if ($user->role->name === UserRole::Seller) {
            return Response::deny();
        }

        return $this->view($user, $sale);
    }
}
