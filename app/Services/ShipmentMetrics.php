<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Support\Period;
use Illuminate\Support\Collection;

class ShipmentMetrics
{
    /** Pengiriman yang dibuat dalam periode. */
    public function forPeriod(Period $period): array
    {
        return $this->classify(
            Shipment::query()
                ->whereBetween('created_at', [$period->start, $period->end])
                ->get(['id', 'status', 'eta_at'])
        );
    }

    /** Kondisi saat ini: semua pengiriman yang belum selesai, kapan pun dibuat. */
    public function live(): array
    {
        return $this->classify(
            Shipment::query()
                ->whereNotIn('status', [ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value])
                ->get(['id', 'status', 'eta_at'])
        );
    }

    /**
     * Kategori saling lepas: success, failed, late, moving, waiting.
     * Terlambat = belum selesai dan estimasi tiba sudah lewat.
     */
    public function classify(Collection $rows): array
    {
        $c = ['total' => 0, 'success' => 0, 'failed' => 0, 'late' => 0, 'moving' => 0, 'waiting' => 0];

        foreach ($rows as $s) {
            $c['total']++;

            if ($s->status === ShipmentStatus::Completed) {
                $c['success']++;
            } elseif ($s->status === ShipmentStatus::Cancelled) {
                $c['failed']++;
            } elseif ($s->is_late) {
                $c['late']++;
            } elseif (in_array($s->status, DriverLocationService::TRACKABLE, true)) {
                $c['moving']++;
            } else {
                $c['waiting']++;
            }
        }

        $finished = $c['success'] + $c['failed'];
        $c['success_rate'] = $finished > 0 ? round($c['success'] / $finished * 100, 1) : 0.0;

        return $c;
    }

    /** @return array{percent: ?int, text: string} */
    public static function delta(float|int $current, float|int $previous): array
    {
        if ($previous == 0) {
            return $current == 0
                ? ['percent' => 0, 'text' => 'Tetap']
                : ['percent' => null, 'text' => 'Baru'];
        }

        return ['percent' => (int) round(($current - $previous) / $previous * 100), 'text' => ''];
    }

    public static function deltaText(array $delta): string
    {
        if ($delta['percent'] === null || $delta['text'] === 'Tetap') {
            return $delta['text'];
        }

        return $delta['percent'] === 0 ? '0%' : sprintf('%+d%%', $delta['percent']);
    }
}