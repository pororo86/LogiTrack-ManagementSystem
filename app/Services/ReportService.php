<?php

namespace App\Services;

use App\Enums\FailureCategory;
use App\Enums\ShipmentStatus;
use App\Models\Driver;
use App\Models\Shipment;

class ReportService
{
    private const TZ = 'Asia/Jakarta';

    public function summaryFor(Driver $driver, int $days): array
    {
        $start = now(self::TZ)->startOfDay()->subDays($days - 1);
        $end = now(self::TZ)->endOfDay();

        $shipments = Shipment::where('driver_id', $driver->id)
            ->where('status', '!=', ShipmentStatus::Draft->value)
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->with('vehicle:id,plate_number')
            ->get(['id', 'vehicle_id', 'status', 'failure_category', 'created_at']);

        $successList = $shipments->filter(fn ($s) => $s->status === ShipmentStatus::Completed);
        $failedList = $shipments->filter(fn ($s) => $s->status === ShipmentStatus::Cancelled);

        $success = $successList->count();
        $failed = $failedList->count();
        $total = $success + $failed; // sama dengan rumus layar Laporan Flutter

        $perDay = $shipments->countBy(
            fn ($s) => $s->created_at->copy()->setTimezone(self::TZ)->toDateString()
        );

        $daily = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $daily[] = ['date' => $date, 'count' => (int) $perDay->get($date, 0)];
        }

        $vehicles = $shipments
            ->filter(fn ($s) => $s->vehicle !== null)
            ->groupBy(fn ($s) => $s->vehicle->plate_number)
            ->map(fn ($g) => $g->count())
            ->sortDesc()
            ->take(5)
            ->map(fn ($count, $plate) => ['plate_number' => $plate, 'count' => $count])
            ->values();

        $reasons = $failedList
            ->groupBy(fn ($s) => $s->failure_category?->value ?? 'other')
            ->map(fn ($g, $code) => [
                'code' => $code,
                'label' => FailureCategory::tryFrom($code)?->getLabel() ?? 'Lainnya',
                'count' => $g->count(),
            ])
            ->sortByDesc('count')
            ->values();

        return [
            'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $days],
            'total' => $total,
            'success' => $success,
            'failed' => $failed,
            'in_progress' => $shipments->count() - $total,
            'success_rate' => $total > 0 ? (int) round($success / $total * 100) : 0,
            'daily' => $daily,
            'vehicles' => $vehicles,
            'failures' => ['total' => $failed, 'reasons' => $reasons],
        ];
    }
}