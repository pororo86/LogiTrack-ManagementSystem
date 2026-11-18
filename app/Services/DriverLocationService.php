<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Exceptions\ShipmentRuleException;
use App\Models\Driver;
use App\Models\DriverLocation;
use App\Models\Shipment;
use App\Events\DriverLocationUpdated;
use App\Support\Realtime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DriverLocationService
{
    /** Tahap shipment yang boleh mengirim lokasi. */
    public const TRACKABLE = [
        ShipmentStatus::InTransit,
        ShipmentStatus::Arrived,
        ShipmentStatus::Unloading,
        ShipmentStatus::Unloaded,
        ShipmentStatus::NextDestination,
        ShipmentStatus::Warehouse,
    ];

    public const REASONS = [
        'accuracy_poor' => 'akurasi GPS terlalu buruk',
        'too_old' => 'data terlalu lama',
        'out_of_order' => 'urutan waktu tidak valid',
        'too_frequent' => 'terlalu sering',
        'implausible_jump' => 'perpindahan tidak masuk akal',
        'stationary' => 'posisi tidak berubah',
    ];

    public function __construct(private GeoService $geo)
    {
    }

    /** @return string[] */
    public static function trackableValues(): array
    {
        return array_map(fn (ShipmentStatus $s) => $s->value, self::TRACKABLE);
    }

    /**
     * Terima satu titik lokasi.
     *
     * @return array{stored: bool, reason: ?string, location: ?DriverLocation, interval_seconds: int}
     */
    public function record(Driver $driver, Shipment $shipment, array $data): array
    {
        if (! in_array($shipment->status, self::TRACKABLE, true)) {
            throw ShipmentRuleException::conflict(
                'Pelacakan lokasi hanya aktif selama perjalanan.',
                'tracking_not_active',
                ['current_status' => $shipment->status->value],
            );
        }

        $now = now();
        $recordedAt = Carbon::parse($data['recorded_at']);

        if ($recordedAt->greaterThan($now->copy()->addSeconds(60))) {
            throw ShipmentRuleException::rejected(
                'Jam perangkat Anda tidak sesuai. Perbaiki tanggal dan jam di pengaturan perangkat.',
                'timestamp_future',
            );
        }

        [$location, $reason] = DB::transaction(function () use ($driver, $shipment, $data, $recordedAt, $now) {
            // Kunci baris driver: dua request bersamaan tidak saling menyalip.
            $locked = Driver::whereKey($driver->id)->lockForUpdate()->firstOrFail();

            // Kabar dari driver tetap dicatat walau titiknya diabaikan.
            $locked->update(['last_seen_at' => $now]);

            $reason = $this->ignoreReason($locked->id, $data, $recordedAt, $now);
            if ($reason !== null) {
                return [null, $reason];
            }

            return [DriverLocation::create([
                'driver_id' => $locked->id,
                'shipment_id' => $shipment->id,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'accuracy' => $data['accuracy'],
                'speed' => $data['speed'] ?? null,
                'heading' => $data['heading'] ?? null,
                'recorded_at' => $recordedAt,
            ]), null];
        });

        if ($location !== null) {
            Cache::put(self::cacheKey($driver->id), $this->snapshot($location), now()->addDay());
            Log::debug('driver.location', ['driver_id' => $driver->id, 'shipment_id' => $shipment->id]);
                        Realtime::emit('location', fn () => event(DriverLocationUpdated::fromLocation($location)));
        } else {
            Log::debug('driver.location_ignored', ['driver_id' => $driver->id, 'reason' => $reason]);
        }

        return [
            'stored' => $location !== null,
            'reason' => $reason,
            'location' => $location,
            'interval_seconds' => (int) config('logitrack.location_interval_seconds'),
        ];
    }

    /** Posisi terakhir driver (cache, lalu database). Dasar marker di dashboard. */
    public function latestFor(Driver $driver): ?array
    {
        $cached = Cache::get(self::cacheKey($driver->id));
        if ($cached !== null) {
            return $cached;
        }

        $last = DriverLocation::where('driver_id', $driver->id)->orderByDesc('recorded_at')->first();
        if ($last === null) {
            return null;
        }

        $snapshot = $this->snapshot($last);
        Cache::put(self::cacheKey($driver->id), $snapshot, now()->addDay());

        return $snapshot;
    }

    public static function cacheKey(int $driverId): string
    {
        return "driver:{$driverId}:latest";
    }

    // ------------------------------------------------------------ helper

    private function ignoreReason(int $driverId, array $d, Carbon $at, Carbon $now): ?string
    {
        $cfg = config('logitrack.location');

        if ((float) $d['accuracy'] > (float) config('logitrack.gps.max_accuracy')) {
            return 'accuracy_poor';
        }
        if ($at->lessThan($now->copy()->subSeconds((int) config('logitrack.gps.max_age_seconds')))) {
            return 'too_old';
        }

        $last = DriverLocation::where('driver_id', $driverId)->orderByDesc('recorded_at')->first();
        if ($last === null) {
            return null;
        }

        $dt = $at->getTimestamp() - $last->recorded_at->getTimestamp();
        if ($dt <= 0) {
            return 'out_of_order';
        }
        if ($dt < $cfg['min_interval_seconds']) {
            return 'too_frequent';
        }

        $dist = $this->geo->distanceMeters(
            $last->latitude, $last->longitude, (float) $d['latitude'], (float) $d['longitude']
        );

        if ($dist > 200 && ($dist / $dt) > $cfg['max_speed_ms']) {
            Log::warning('driver.location_jump', [
                'driver_id' => $driverId, 'distance' => round($dist), 'seconds' => $dt,
            ]);

            return 'implausible_jump';
        }

        if ($dist < $cfg['stationary_meters'] && $dt < $cfg['stationary_seconds']) {
            return 'stationary';
        }

        return null;
    }

    private function snapshot(DriverLocation $l): array
    {
        return [
            'driver_id' => $l->driver_id,
            'shipment_id' => $l->shipment_id,
            'latitude' => $l->latitude,
            'longitude' => $l->longitude,
            'accuracy' => $l->accuracy,
            'speed' => $l->speed,
            'heading' => $l->heading,
            'recorded_at' => $l->recorded_at->toIso8601String(),
        ];
    }
}