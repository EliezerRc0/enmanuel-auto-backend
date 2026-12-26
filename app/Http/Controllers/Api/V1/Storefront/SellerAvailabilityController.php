<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Actions\Appointments\GetAvailableAppointmentSlotsAction;
use App\Enums\AppointmentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\SellerAvailabilityRequest;
use App\Support\PublicSeller;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;

class SellerAvailabilityController extends Controller
{
    /**
     * List the free slots of a seller.
     *
     * The answer only contains the slots that can be booked. It never exposes
     * the appointments of other customers.
     */
    public function index(SellerAvailabilityRequest $request, string $slug, GetAvailableAppointmentSlotsAction $action): JsonResponse
    {
        $seller = PublicSeller::bySlug($slug);
        $timezone = new DateTimeZone(PublicSeller::timezoneOf($seller));

        $start = $request->validated('date') !== null
            ? CarbonImmutable::parse($request->validated('date'), $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->startOfDay();

        $days = (int) ($request->validated('days') ?? 1);
        $type = $request->validated('appointment_type') !== null
            ? AppointmentType::from($request->validated('appointment_type'))
            : null;
        $vehicleId = $request->validated('vehicle_id');

        $schedule = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $localDate = $start->addDays($offset);

            $schedule[] = [
                'date' => $localDate->format('Y-m-d'),
                'slots' => array_map(
                    fn (array $slot): array => [
                        'start_at' => $slot['start_at']->toIso8601String(),
                        'end_at' => $slot['end_at']->toIso8601String(),
                        'local_start' => $slot['start_at']->setTimezone($timezone)->toIso8601String(),
                        'local_end' => $slot['end_at']->setTimezone($timezone)->toIso8601String(),
                    ],
                    $action->execute($seller, $localDate, $type, $vehicleId),
                ),
            ];
        }

        return response()->json([
            'data' => [
                'timezone' => $timezone->getName(),
                'days' => $schedule,
            ],
            'message' => 'Availability retrieved successfully.',
        ]);
    }
}
