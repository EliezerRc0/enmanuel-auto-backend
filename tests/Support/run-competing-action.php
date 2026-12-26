<?php

/*
 * Runs one business action in its own process, with its own database session,
 * so that a test can make it compete with an open transaction.
 *
 * Usage: php run-competing-action.php <action> <json arguments>
 */

declare(strict_types=1);

use App\Actions\Appointments\ScheduleAppointmentAction;
use App\Actions\Inventory\ChangeVehiclePriceAction;
use App\Actions\Inventory\SetPrimaryVehicleImageAction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$arguments = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);

try {
    match ($argv[1]) {
        'change-price' => $app->make(ChangeVehiclePriceAction::class)->execute(
            User::findOrFail($arguments['actor']),
            Vehicle::findOrFail($arguments['vehicle']),
            $arguments['price'],
        ),
        'set-primary-image' => $app->make(SetPrimaryVehicleImageAction::class)->execute(
            Vehicle::findOrFail($arguments['vehicle']),
            VehicleImage::findOrFail($arguments['image']),
        ),
        'schedule-appointment' => $app->make(ScheduleAppointmentAction::class)->execute($arguments),
    };

    echo 'ok';
} catch (Throwable $exception) {
    echo $exception::class.': '.$exception->getMessage();
}
