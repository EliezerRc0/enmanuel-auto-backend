<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Actions\Appointments\ScheduleAppointmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreAppointmentRequest;
use App\Http\Resources\PublicAppointmentResource;
use App\Models\Appointment;
use App\Support\AppointmentStatusLink;
use Illuminate\Http\JsonResponse;

class AppointmentController extends Controller
{
    /**
     * Book an appointment for a visitor without an account.
     */
    public function store(StoreAppointmentRequest $request, ScheduleAppointmentAction $action): JsonResponse
    {
        $appointment = $action->execute($request->validated());

        return response()->json([
            'data' => [...(new PublicAppointmentResource($appointment))->resolve(), 'status_path' => AppointmentStatusLink::path($appointment)],
            'message' => 'Appointment scheduled successfully.',
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function status(string $appointment): JsonResponse
    {
        return response()->json([
            'data' => (new PublicAppointmentResource(Appointment::findOrFail($appointment)))->resolve(),
        ])->header('Cache-Control', 'no-store');
    }
}
