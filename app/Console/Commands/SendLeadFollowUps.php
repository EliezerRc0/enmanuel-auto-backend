<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Notifications\LeadFollowUpNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendLeadFollowUps extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'leads:send-follow-ups';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notify the sellers of the leads whose follow up is due.';

    public function handle(): int
    {
        $open = array_map(
            fn (LeadStatus $status): string => $status->value,
            array_filter(LeadStatus::cases(), fn (LeadStatus $status): bool => $status !== LeadStatus::Won && $status !== LeadStatus::Lost),
        );

        $leads = Lead::whereNotNull('next_follow_up_at')
            ->where('next_follow_up_at', '<=', now())
            ->whereIn('status', $open)
            ->with(['seller.user', 'customer'])
            ->get();

        $sent = 0;

        foreach ($leads as $lead) {
            $user = $lead->seller?->user;

            if ($user === null) {
                continue;
            }

            // The key is bound to the scheduled moment, so a retried run does
            // not notify the same follow up twice and a rescheduled follow up
            // is notified again.
            $key = 'lead-follow-up:'.$lead->getKey().':'.$lead->next_follow_up_at->format('Y-m-d H:i');

            if (! Cache::add($key, true, now()->addDays(30))) {
                continue;
            }

            $user->notify(new LeadFollowUpNotification($lead));
            $sent++;
        }

        $this->info("{$sent} lead follow ups sent.");

        return self::SUCCESS;
    }
}
