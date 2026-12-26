<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\UserRole;
use App\Events\AppointmentScheduled;
use App\Models\Seller;
use App\Models\User;
use App\Notifications\NewAppointmentRequestNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

class SendNewAppointmentRequestNotification
{
    /**
     * Notify the seller and the administrators who can act on the request.
     */
    public function handle(AppointmentScheduled $event): void
    {
        $seller = $event->appointment->seller()->with('user')->first();

        if ($seller === null) {
            return;
        }

        $recipients = $this->administrators($seller);

        if ($seller->user !== null) {
            $recipients->push($seller->user);
        }

        Notification::send($recipients->unique('id'), new NewAppointmentRequestNotification($event->appointment));
    }

    /**
     * The active administrators of the dealership, or the super administrators
     * when nobody manages it.
     *
     * @return Collection<int, User>
     */
    private function administrators(Seller $seller): Collection
    {
        $administrators = $this->active(UserRole::Admin, $seller->dealership_id);

        return $administrators->isEmpty() ? $this->active(UserRole::SuperAdmin) : $administrators;
    }

    /**
     * @return Collection<int, User>
     */
    private function active(UserRole $role, ?string $dealershipId = null): Collection
    {
        return User::where('is_active', true)
            ->whereRelation('role', 'name', $role->value)
            ->when($dealershipId !== null, fn ($users) => $users->where('dealership_id', $dealershipId))
            ->get();
    }
}
