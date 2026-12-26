<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Appointments\ExpirePendingAppointmentsAction;
use Illuminate\Console\Command;

class ExpirePendingAppointments extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:expire-pending';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cancel the pending appointments that exceeded their confirmation window.';

    public function handle(ExpirePendingAppointmentsAction $action): int
    {
        $expired = $action->execute();

        $this->info("{$expired} pending appointments expired.");

        return self::SUCCESS;
    }
}
