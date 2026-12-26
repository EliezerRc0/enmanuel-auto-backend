<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;

class AccessScope
{
    public function canAccess(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return match ($user->role->name) {
            UserRole::SuperAdmin => true,
            UserRole::Admin => $user->dealership_id !== null && $user->dealership?->is_active === true,
            UserRole::Seller => $user->seller?->is_active === true && $user->seller->dealership?->is_active === true,
            UserRole::Collaborator => false,
        };
    }

    public function sellerOwned(Builder $query, User $user): Builder
    {
        if (! $this->canAccess($user)) {
            return $query->whereRaw('1 = 0');
        }

        return match ($user->role->name) {
            UserRole::SuperAdmin => $query,
            UserRole::Admin => $query->whereHas('seller', fn (Builder $seller) => $seller->withoutGlobalScope(SoftDeletingScope::class)->where('dealership_id', $user->dealership_id)),
            UserRole::Seller => $query->where('seller_id', $user->seller->id),
            UserRole::Collaborator => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function customers(Builder $query, User $user): Builder
    {
        if (! $this->canAccess($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role->name === UserRole::SuperAdmin) {
            return $query;
        }

        return $query->where(function (Builder $customers) use ($user): void {
            $customers->whereHas('leads', fn (Builder $leads) => $this->sellerOwned($leads->withoutGlobalScope(SoftDeletingScope::class), $user))
                ->orWhereHas('appointments', fn (Builder $appointments) => $this->sellerOwned($appointments, $user))
                ->orWhereHas('sales', fn (Builder $sales) => $this->sellerOwned($sales, $user));
        });
    }

    public function canManageStaff(User $user): bool
    {
        return $this->canAccess($user) && in_array($user->role->name, [UserRole::SuperAdmin, UserRole::Admin], true);
    }

    /**
     * Resolve the seller that a user is allowed to assign to a new resource.
     *
     * The seller identifier sent by the client is never trusted on its own: a
     * seller always works with their own profile, an administrator can only
     * pick a seller of their dealership, and a super administrator can pick
     * any seller of the platform.
     */
    public function resolveSeller(User $user, ?string $sellerId): Seller
    {
        if (! $this->canAccess($user)) {
            throw new AuthorizationException;
        }

        if ($user->role->name === UserRole::Seller) {
            $seller = $user->seller;

            if ($seller === null || ($sellerId !== null && $sellerId !== $seller->id)) {
                throw ValidationException::withMessages([
                    'seller_id' => ['The seller must be the authenticated seller profile.'],
                ]);
            }

            return $seller;
        }

        if ($sellerId === null) {
            throw ValidationException::withMessages([
                'seller_id' => ['A seller is required.'],
            ]);
        }

        $query = Seller::query()->whereKey($sellerId);

        if ($user->role->name === UserRole::Admin) {
            $query->where('dealership_id', $user->dealership_id);
        }

        $seller = $query->first();

        if ($seller === null) {
            throw ValidationException::withMessages([
                'seller_id' => ['The selected seller is not available in your scope.'],
            ]);
        }

        return $seller;
    }

    public function staff(Builder $query, User $user): Builder
    {
        if (! $this->canManageStaff($user)) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->role->name === UserRole::SuperAdmin) {
            return $query;
        }

        return $query->whereHas('role', fn (Builder $roles) => $roles->whereIn('name', [UserRole::Seller->value, UserRole::Collaborator->value]))
            ->where(function (Builder $staff) use ($user): void {
                $staff->whereHas('seller', fn (Builder $seller) => $seller->withoutGlobalScope(SoftDeletingScope::class)->where('dealership_id', $user->dealership_id))
                    ->orWhere(function (Builder $unassigned) use ($user): void {
                        $unassigned->whereDoesntHave('seller', fn (Builder $seller) => $seller->withoutGlobalScope(SoftDeletingScope::class))
                            ->where('dealership_id', $user->dealership_id);
                    });
            });
    }
}
