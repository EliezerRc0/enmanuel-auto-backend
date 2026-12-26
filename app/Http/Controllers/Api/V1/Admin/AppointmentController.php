<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Appointments\CancelAppointmentAction;
use App\Actions\Appointments\CompleteAppointmentAction;
use App\Actions\Appointments\ConfirmAppointmentAction;
use App\Actions\Appointments\MarkAppointmentAsNoShowAction;
use App\Actions\Appointments\RescheduleAppointmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelAppointmentRequest;
use App\Http\Requests\Admin\RescheduleAppointmentRequest;
use App\Http\Requests\Admin\UpdateAppointmentStatusRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AppointmentController extends Controller
{
    /**
     * Relations loaded for the listing.
     *
     * @var list<string>
     */
    private const LIST_RELATIONS = ['customer', 'seller', 'dealership', 'vehicle.vehicleModel.brand'];

    /**
     * Relations loaded for a single appointment, including its history.
     *
     * @var list<string>
     */
    private const DETAIL_RELATIONS = [
        'customer', 'seller', 'dealership', 'vehicle.vehicleModel.brand', 'vehicle.trim',
        'vehicle.images', 'statusHistory.changedBy',
    ];

    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Appointment::class);

        $query = $scope->sellerOwned(Appointment::query(), $request->user())
            ->with(self::LIST_RELATIONS)
            ->orderBy('start_at')
            ->orderBy('id');

        return AppointmentResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(Appointment $appointment): JsonResponse
    {
        Gate::authorize('view', $appointment);

        return $this->respond($appointment->load(self::DETAIL_RELATIONS), 'Appointment retrieved successfully.');
    }

    public function confirm(UpdateAppointmentStatusRequest $request, Appointment $appointment, ConfirmAppointmentAction $action): JsonResponse
    {
        $updated = $action->execute($appointment, $request->user(), $request->validated('seller_notes'));

        return $this->respond($updated->load(self::DETAIL_RELATIONS), 'Appointment confirmed successfully.');
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment, CancelAppointmentAction $action): JsonResponse
    {
        $updated = $action->execute(
            $appointment,
            $request->user(),
            $request->validated('cancellation_reason'),
            $request->validated('seller_notes'),
        );

        return $this->respond($updated->load(self::DETAIL_RELATIONS), 'Appointment cancelled successfully.');
    }

    public function complete(UpdateAppointmentStatusRequest $request, Appointment $appointment, CompleteAppointmentAction $action): JsonResponse
    {
        $updated = $action->execute($appointment, $request->user(), $request->validated('seller_notes'));

        return $this->respond($updated->load(self::DETAIL_RELATIONS), 'Appointment completed successfully.');
    }

    public function reschedule(RescheduleAppointmentRequest $request, Appointment $appointment, RescheduleAppointmentAction $action): JsonResponse
    {
        $updated = $action->execute(
            $appointment,
            $request->user(),
            $request->validated('start_at'),
            $request->validated('seller_notes'),
        );

        return $this->respond($updated->load(self::DETAIL_RELATIONS), 'Appointment rescheduled successfully.');
    }

    public function noShow(UpdateAppointmentStatusRequest $request, Appointment $appointment, MarkAppointmentAsNoShowAction $action): JsonResponse
    {
        $updated = $action->execute($appointment, $request->user(), $request->validated('seller_notes'));

        return $this->respond($updated->load(self::DETAIL_RELATIONS), 'Appointment marked as no show successfully.');
    }

    private function respond(Appointment $appointment, string $message): JsonResponse
    {
        return response()->json([
            'data' => (new AppointmentResource($appointment))->resolve(),
            'message' => $message,
        ]);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }
}
