<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DashboardRequest;
use App\Models\Appointment;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Queries\DashboardMetrics;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    public function overview(DashboardRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Vehicle::class);

        return $this->respond($request, fn ($user, $from, $to): array => $this->metrics->overview($user, $from, $to));
    }

    public function sales(DashboardRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        return $this->respond($request, fn ($user, $from, $to): array => $this->metrics->sales($user, $from, $to));
    }

    public function leads(DashboardRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Lead::class);

        return $this->respond($request, fn ($user, $from, $to): array => $this->metrics->leads($user, $from, $to));
    }

    public function appointments(DashboardRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Appointment::class);

        return $this->respond($request, fn ($user, $from, $to): array => $this->metrics->appointments($user, $from, $to));
    }

    public function commissions(DashboardRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        return $this->respond($request, fn ($user, $from, $to): array => $this->metrics->commissions($user, $from, $to));
    }

    /**
     * @param  callable(User, CarbonInterface, CarbonInterface): array<string, mixed>  $metrics
     */
    private function respond(DashboardRequest $request, callable $metrics): JsonResponse
    {
        $range = $this->metrics->range($request->validated('from'), $request->validated('to'));

        return response()->json([
            'data' => [
                'range' => [
                    'from' => $range['from']->toIso8601String(),
                    'to' => $range['to']->toIso8601String(),
                ],
                ...$metrics($request->user(), $range['from'], $range['to']),
            ],
            'message' => 'Dashboard metrics retrieved successfully.',
        ]);
    }
}
