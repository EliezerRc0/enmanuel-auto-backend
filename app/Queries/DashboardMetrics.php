<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\AppointmentStatus;
use App\Enums\LeadStatus;
use App\Enums\VehicleStatus;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AccessScope;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Aggregations of the commercial dashboard.
 *
 * Every query is limited to the scope of the authenticated user and resolved
 * with SQL aggregations, so the metrics never load the records into memory.
 * The formulas are documented in docs/business-rules.md.
 */
final class DashboardMetrics
{
    public function __construct(private readonly AccessScope $scope) {}

    /**
     * Resolve the requested range, defaulting to the last 30 days.
     *
     * @return array{from: CarbonImmutable, to: CarbonImmutable}
     */
    public function range(?string $from, ?string $to): array
    {
        $end = $to === null ? CarbonImmutable::now() : CarbonImmutable::parse($to)->endOfDay();
        $start = $from === null ? $end->subDays(30)->startOfDay() : CarbonImmutable::parse($from)->startOfDay();

        return ['from' => $start, 'to' => $end];
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'vehicles' => $this->vehicleCounts($user),
            'customers' => $this->scope->customers(Customer::query(), $user)
                ->whereBetween('created_at', [$from, $to])
                ->count(),
            'leads' => $this->leadCounts($user, $from, $to),
            'appointments' => $this->appointmentCounts($user, $from, $to),
            'sales' => $this->saleTotals($user, $from, $to),
            'commissions' => $this->commissionTotals($user, $from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sales(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'totals' => $this->saleTotals($user, $from, $to),
            'monthly' => $this->monthlySales($user, $from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function leads(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $counts = $this->leadCounts($user, $from, $to);

        return [
            'counts' => $counts,
            'conversion' => $this->ratio($counts['won'], $counts['total']),
            'by_source' => $this->leadsBySource($user, $from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function appointments(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'counts' => $this->appointmentCounts($user, $from, $to),
            'conversion_to_sales' => $this->appointmentConversion($user, $from, $to),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function commissions(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'totals' => $this->commissionTotals($user, $from, $to),
            'by_status' => $this->commissionsByStatus($user, $from, $to),
        ];
    }

    /**
     * @return array{available: int, reserved: int, sold: int, published: int}
     */
    private function vehicleCounts(User $user): array
    {
        $query = $this->scope->sellerOwned(Vehicle::query(), $user);

        $byStatus = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'available' => (int) $byStatus->get(VehicleStatus::Available->value, 0),
            'reserved' => (int) $byStatus->get(VehicleStatus::Reserved->value, 0),
            'sold' => (int) $byStatus->get(VehicleStatus::Sold->value, 0),
            'published' => (clone $query)
                ->where('is_published', true)
                ->where('status', '!=', VehicleStatus::Sold->value)
                ->count(),
        ];
    }

    /**
     * @return array{new: int, total: int, won: int, pending_contact: int}
     */
    private function leadCounts(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $query = $this->scope->sellerOwned(Lead::query(), $user)->whereBetween('created_at', [$from, $to]);

        $byStatus = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $open = array_map(
            fn (LeadStatus $status): string => $status->value,
            array_filter(LeadStatus::cases(), fn (LeadStatus $status): bool => $status !== LeadStatus::Won && $status !== LeadStatus::Lost),
        );

        return [
            'new' => (int) $byStatus->get(LeadStatus::New->value, 0),
            'total' => (int) $byStatus->sum(),
            'won' => (int) $byStatus->get(LeadStatus::Won->value, 0),
            'pending_contact' => (clone $query)
                ->whereNull('last_contact_at')
                ->whereIn('status', $open)
                ->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function appointmentCounts(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $byStatus = $this->scope->sellerOwned(Appointment::query(), $user)
            ->whereBetween('start_at', [$from, $to])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];

        foreach (AppointmentStatus::cases() as $status) {
            $counts[$status->value] = (int) $byStatus->get($status->value, 0);
        }

        return $counts;
    }

    /**
     * @return array{total: int, amount: string}
     */
    private function saleTotals(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->scope->sellerOwned(Sale::query(), $user)
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(final_sale_price), 0) as amount')
            ->toBase()
            ->first();

        return ['total' => (int) $row->total, 'amount' => (string) $row->amount];
    }

    /**
     * @return list<array{month: string, total: int, amount: string}>
     */
    private function monthlySales(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $month = $this->monthExpression();

        return $this->scope->sellerOwned(Sale::query(), $user)
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw("{$month} as month, COUNT(*) as total, COALESCE(SUM(final_sale_price), 0) as amount")
            ->groupByRaw($month)
            ->orderByRaw($month)
            ->toBase()
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->month,
                'total' => (int) $row->total,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }

    /**
     * @return array{pending: string, paid: string}
     */
    private function commissionTotals(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $row = $this->scope->sellerOwned(Sale::query(), $user)
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN commission_status = 'pending' THEN COALESCE(commission_amount, 0) + COALESCE(bonus_amount, 0) ELSE 0 END), 0) as pending, ".
                "COALESCE(SUM(CASE WHEN commission_status = 'paid' THEN COALESCE(commission_amount, 0) + COALESCE(bonus_amount, 0) ELSE 0 END), 0) as paid"
            )
            ->toBase()
            ->first();

        return ['pending' => (string) $row->pending, 'paid' => (string) $row->paid];
    }

    /**
     * @return list<array{status: string, total: int, amount: string}>
     */
    private function commissionsByStatus(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->scope->sellerOwned(Sale::query(), $user)
            ->whereBetween('sold_at', [$from, $to])
            ->selectRaw(
                'commission_status, COUNT(*) as total, '.
                'COALESCE(SUM(COALESCE(commission_amount, 0) + COALESCE(bonus_amount, 0)), 0) as amount'
            )
            ->groupBy('commission_status')
            ->orderBy('commission_status')
            ->toBase()
            ->get()
            ->map(fn ($row): array => [
                'status' => (string) $row->commission_status,
                'total' => (int) $row->total,
                'amount' => (string) $row->amount,
            ])
            ->all();
    }

    /**
     * @return list<array{source: string, total: int}>
     */
    private function leadsBySource(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->scope->sellerOwned(Lead::query(), $user)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->orderBy('source')
            ->toBase()
            ->get()
            ->map(fn ($row): array => [
                'source' => (string) $row->source,
                'total' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * Share of the customers with an appointment in the range that ended up
     * buying. Null when there is no appointment in the range.
     */
    private function appointmentConversion(User $user, CarbonInterface $from, CarbonInterface $to): ?float
    {
        $customers = $this->scope->sellerOwned(Appointment::query(), $user)
            ->whereBetween('start_at', [$from, $to])
            ->distinct()
            ->pluck('customer_id');

        if ($customers->isEmpty()) {
            return null;
        }

        $buyers = $this->scope->sellerOwned(Sale::query(), $user)
            ->whereIn('customer_id', $customers)
            ->distinct()
            ->count('customer_id');

        return $this->ratio($buyers, $customers->count());
    }

    /**
     * A ratio without denominator is null, not zero.
     */
    private function ratio(int $numerator, int $denominator): ?float
    {
        return $denominator === 0 ? null : round($numerator / $denominator, 4);
    }

    private function monthExpression(): string
    {
        return DB::getDriverName() === 'pgsql'
            ? "to_char(sold_at, 'YYYY-MM')"
            : "strftime('%Y-%m', sold_at)";
    }
}
