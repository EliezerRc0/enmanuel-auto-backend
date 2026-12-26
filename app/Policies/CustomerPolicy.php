<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Support\AccessScope;
use Illuminate\Auth\Access\Response;

class CustomerPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $this->scope->canAccess($user);
    }

    public function view(User $user, Customer $customer): Response
    {
        $visible = $this->scope->customers(Customer::query(), $user)->whereKey($customer->getKey())->exists();

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Customer $customer): Response
    {
        return $this->view($user, $customer);
    }
}
