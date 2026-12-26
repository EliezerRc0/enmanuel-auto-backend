<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\LeadCreated;
use App\Notifications\NewLeadNotification;

class SendNewLeadNotification
{
    public function handle(LeadCreated $event): void
    {
        $seller = $event->lead->seller()->with('user')->first();

        $seller?->user?->notify(new NewLeadNotification($event->lead));
    }
}
