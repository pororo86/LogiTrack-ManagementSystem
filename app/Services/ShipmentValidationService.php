<?php

namespace App\Services;

use App\Enums\DestinationStatus;
use App\Enums\DriverStatus;
use App\Enums\ShipmentStatus;
use App\Enums\ValidationType;
use App\Enums\VehicleStatus;
use App\Exceptions\ShipmentRuleException;
use App\Models\Shipment;
use App\Models\ShipmentDestination;
use App\Models\ShipmentStatusHistory;
use App\Models\ShipmentValidation;
use App\Models\User;
use App\Jobs\ProcessShipmentPhoto;
use App\Support\Background;
use App\Events\ValidationSubmitted;
use App\Support\Realtime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

class ShipmentValidationService
{
    public function __construct(
        private ShipmentStatusMachine $machine,
        private GeoService $geo,
        private PhotoStorageService $photos,
    ) {
    }

    /**
     * Satu bukti validasi = foto + GPS + perubahan status, dalam satu transaksi.
     * Semua keputusan (valid/tidak, status baru) dihitung di sini, bukan di Flutter.
     */
    public function submit(Shipment $shipment, User $user, array $data, ?UploadedFile $photo): ShipmentValidation
    {
        $type = ValidationType::from($data['validation_type']);
        $driver = $user->driver;
        $received = now();
        $captured = Carbon::parse($data['captured_at']);
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $accuracy = (float) $data['accuracy'];
        $clientUuid = filled($data['client_uuid'] ?? null) ? (string) $data['client_uuid'] : null;
        $queued = filter_var($data['queued'] ?? false, FILTER_VALIDATE_BOOLEAN);

        // Kiriman ulang dari antrean offline: jangan diproses dua kali.
        if ($clientUuid !== null && ($existing = $this->findReplay($shipment, $driver->id, $clientUuid))) {
            return $existing;
        }

        // Pemeriksaan murah dulu (tanpa database).
        $this->assertTimestamp($captured, $received, $shipment, $type, $queued);
        $this->assertAccuracy($accuracy, $shipment, $type);

        if ($photo === null && $type->photoRequired()) {
            throw ShipmentRuleException::rejected('Foto wajib diambil untuk tahap ini.', 'photo_required');
        }
        $meta = $photo ? $this->photos->inspect($photo) : null;

        $stored = null;

        try {
                $validation = DB::transaction(function () use (
                $shipment, $user, $driver, $data, $type, $received, $captured,
                $lat, $lng, $accuracy, $photo, $meta, $clientUuid, &$stored
            ) {
                // Kunci baris: dua kiriman bersamaan tidak bisa sama-sama lolos.
                $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
                $statusBefore = $locked->status;
                                // Permintaan kembar yang tiba bersamaan: yang kedua hanya mengembalikan hasil pertama.
                if ($clientUuid !== null && ($replay = $this->findReplay($locked, $driver->id, $clientUuid))) {
                    return $replay;
                }

                [$destination, $steps, $skipPending] = $this->plan($type, $locked, $data['next_step'] ?? null);
                $target = $this->resolveTarget($type, $locked, $destination);

                // GPS dihitung ulang di server.
                $distance = null;
                $radius = null;
                $gpsValid = true;
                if ($target !== null) {
                    $distance = round($this->geo->distanceMeters($lat, $lng, $target['lat'], $target['lng']), 1);
                    $radius = $target['radius'];
                    $gpsValid = $distance <= $radius;
                }

                if ($type->needsGeofence() && ! $gpsValid) {
                    Log::warning('validation.gps_failed', [
                        'shipment_id' => $locked->id, 'driver_id' => $driver->id, 'type' => $type->value,
                        'distance' => $distance, 'radius' => $radius, 'accuracy' => $accuracy,
                    ]);

                    throw ShipmentRuleException::rejected(
                        sprintf('Anda berjarak %d m dari %s (radius %d m). Dekati lokasi lalu ambil ulang.',
                            (int) round($distance), $target['name'], $radius),
                        'gps_out_of_radius',
                        ['distance' => $distance, 'radius' => $radius, 'target' => $target['name']],
                    );
                }

                if ($photo !== null) {
                    $stored = $this->photos->store($photo, $meta, $locked->id);
                }

                $validation = ShipmentValidation::create([
                    'shipment_id' => $locked->id,
                    'destination_id' => $destination?->id,
                    'driver_id' => $driver->id,
                    'validation_type' => $type,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy' => $accuracy,
                    'distance_from_destination' => $distance,
                    'validation_radius' => $radius,
                    'gps_valid' => $gpsValid,
                    'captured_at' => $captured,
                    'received_at' => $received,
                    'status_before' => $statusBefore->value,
                    'status_after' => $steps[array_key_last($steps)]->value,
                    'remarks' => $data['remarks'] ?? null,
                    'client_uuid' => $clientUuid,
                ]);

                if ($stored !== null) {
                    $validation->photos()->create([
                        'disk' => $stored['disk'],
                        'file_path' => $stored['path'],
                        'original_name' => $meta['original_name'],
                        'mime_type' => $meta['mime'],
                        'file_size' => $meta['size'],
                        'width' => $meta['width'],
                        'height' => $meta['height'],
                        'exif_data' => $meta['exif'],
                    ]);
                }

                // Efek ke tujuan.
                match ($type) {
                    ValidationType::Arrived => $destination->update([
                        'status' => DestinationStatus::Arrived, 'arrival_time' => $received,
                    ]),
                    ValidationType::Unloading => $destination->update(['status' => DestinationStatus::Unloading]),
                    ValidationType::Unloaded => $destination->update([
                        'status' => DestinationStatus::Completed, 'completed_at' => $received,
                    ]),
                    default => null,
                };

                // Kembali ke warehouse lebih awal: tujuan tersisa dilewati.
                $skipped = 0;
                if ($skipPending) {
                    $skipped = $locked->destinations()
                        ->whereNotIn('status', [DestinationStatus::Completed->value, DestinationStatus::Skipped->value])
                        ->update(['status' => DestinationStatus::Skipped->value]);
                }

                foreach ($steps as $step) {
                    $note = $this->noteFor($type, $step);
                    if ($skipped > 0 && $step === ShipmentStatus::Warehouse) {
                        $note .= " ({$skipped} tujuan dilewati)";
                    }
                    $this->move($locked, $step, $user->id, $note);
                }

                $driver->update(['last_seen_at' => now()]);

                // B7+: event(new ValidationSubmitted(...)) dan ShipmentStatusUpdated dikirim di sini
                // (setelah commit) ke Reverb.

                return $validation;
            });
        } catch (Throwable $e) {
            // Transaksi dibatalkan: jangan tinggalkan file yatim di storage.
            if ($stored !== null) {
                $this->photos->delete($stored);
            }
            throw $e;
        }

                if ($validation->wasRecentlyCreated) {
            $this->afterValidation($validation, $shipment, $type);
            Log::info('validation.submitted', [
                'validation_id' => $validation->id, 'shipment_id' => $shipment->id, 'driver_id' => $driver->id,
                'type' => $type->value, 'gps_valid' => $validation->gps_valid, 'queued' => $queued,
                'distance' => $validation->distance_from_destination, 'status_after' => $validation->status_after,
            ]);
            if ($stored !== null) {
                Log::info('photo.uploaded', ['validation_id' => $validation->id, 'bytes' => $meta['size']]);
            }
        }

        return $validation->load('photos');
    }

    /** loaded -> in_transit. Dipanggil Flutter saat layar Dalam Perjalanan dibuka. */
    public function start(Shipment $shipment, User $user): Shipment
    {
        return DB::transaction(function () use ($shipment, $user) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();

            // Idempotent: dipanggil ulang saat sudah berjalan tidak menjadi error.
            if ($locked->status === ShipmentStatus::InTransit) {
                return $locked->load(ShipmentService::DETAIL);
            }

            $this->requireFrom($locked, [ShipmentStatus::Loaded]);
            $this->move($locked, ShipmentStatus::InTransit, $user->id, 'Perjalanan dimulai');

            $locked->update(['start_time' => $locked->start_time ?? now()]);
            $locked->driver?->update(['status' => DriverStatus::OnDelivery]);
            $locked->vehicle?->update(['status' => VehicleStatus::OnDuty]);

            Log::info('shipment.started', ['shipment_id' => $locked->id]);

            return $locked->load(ShipmentService::DETAIL);
        });
    }

    /** unloaded -> completed (selesai tanpa kembali ke warehouse). */
        /** unloaded -> completed (selesai tanpa kembali ke warehouse). */
    public function complete(Shipment $shipment, User $user): Shipment
    {
        $newlyCompleted = false;

        $result = DB::transaction(function () use ($shipment, $user, &$newlyCompleted) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();

            // Idempotent: permintaan ulang dari antrean offline tidak menjadi galat.
            if ($locked->status === ShipmentStatus::Completed) {
                return $locked->load(ShipmentService::DETAIL);
            }

            $this->requireFrom($locked, [ShipmentStatus::Unloaded]);
            $this->move($locked, ShipmentStatus::Completed, $user->id, 'Selesai tanpa kembali ke warehouse');
            $newlyCompleted = true;

            Log::info('shipment.completed', ['shipment_id' => $locked->id]);

            return $locked->load(ShipmentService::DETAIL);
        });

        if ($newlyCompleted) {
            ShipmentNotifier::completed($result);
        }

        return $result;
    }

        /**
     * Pekerjaan latar belakang setelah bukti tersimpan. Dijalankan di luar transaksi,
     * dan kegagalan antrean tidak membatalkan validasi.
     */
    private function afterValidation(ShipmentValidation $validation, Shipment $shipment, ValidationType $type): void
    {
        Realtime::emit('validation', fn () => event(ValidationSubmitted::fromValidation($validation)));
        foreach ($validation->photos as $photo) {
            Background::dispatch('photo.process', fn () => ProcessShipmentPhoto::dispatch($photo));
        }

        if ($type === ValidationType::Arrived) {
            ShipmentNotifier::arrived($shipment, $validation->destination?->company_name);
        }

        if ($validation->status_after === ShipmentStatus::Completed->value) {
            ShipmentNotifier::completed($shipment);
        }
    }

        private function findReplay(Shipment $shipment, int $driverId, string $clientUuid): ?ShipmentValidation
    {
        return ShipmentValidation::where('client_uuid', $clientUuid)
            ->where('shipment_id', $shipment->id)
            ->where('driver_id', $driverId)
            ->first();
    }
    // ------------------------------------------------------------ rencana per tahap

    /**
     * Menentukan: tujuan yang terlibat, urutan status yang dilalui, dan
     * apakah sisa tujuan harus dilewati. Sekaligus memeriksa status saat ini.
     *
     * @return array{0: ?ShipmentDestination, 1: ShipmentStatus[], 2: bool}
     */
    private function plan(ValidationType $type, Shipment $s, ?string $nextStep): array
    {
        $from = $s->status;
        $destination = null;
        $skipPending = false;

        switch ($type) {
            case ValidationType::ReadyToShip:
                $this->requireFrom($s, [ShipmentStatus::Assigned]);
                $steps = [ShipmentStatus::ReadyForLoading];
                break;

            case ValidationType::Loading:
                $this->requireFrom($s, [ShipmentStatus::ReadyForLoading]);
                $steps = [ShipmentStatus::Loading];
                break;

            case ValidationType::Loaded:
                $this->requireFrom($s, [ShipmentStatus::ReadyForLoading, ShipmentStatus::Loading]);
                $steps = $from === ShipmentStatus::ReadyForLoading
                    ? [ShipmentStatus::Loading, ShipmentStatus::Loaded]
                    : [ShipmentStatus::Loaded];
                break;

            case ValidationType::Arrived:
                $this->requireFrom($s, [ShipmentStatus::InTransit]);
                $destination = $this->currentDestination($s, [DestinationStatus::Pending]);
                $steps = [ShipmentStatus::Arrived];
                break;

            case ValidationType::Unloading:
                $this->requireFrom($s, [ShipmentStatus::Arrived]);
                $destination = $this->currentDestination($s, [DestinationStatus::Arrived]);
                $steps = [ShipmentStatus::Unloading];
                break;

            case ValidationType::Unloaded:
                $this->requireFrom($s, [ShipmentStatus::Arrived, ShipmentStatus::Unloading]);
                $destination = $this->currentDestination($s, [DestinationStatus::Arrived, DestinationStatus::Unloading]);
                $steps = $from === ShipmentStatus::Arrived
                    ? [ShipmentStatus::Unloading, ShipmentStatus::Unloaded]
                    : [ShipmentStatus::Unloaded];

                $hasMore = $s->destinations()
                    ->where('id', '!=', $destination->id)
                    ->whereNotIn('status', [DestinationStatus::Completed->value, DestinationStatus::Skipped->value])
                    ->exists();
                if ($hasMore) {
                    $steps[] = ShipmentStatus::NextDestination;
                }
                break;

            case ValidationType::Departure:
                if ($nextStep === 'warehouse') {
                    $this->requireFrom($s, [ShipmentStatus::NextDestination, ShipmentStatus::Unloaded]);
                    $this->warehouseOf($s);
                    $steps = [ShipmentStatus::Warehouse];
                    $skipPending = true;
                } else {
                    $this->requireFrom($s, [ShipmentStatus::NextDestination]);
                    $steps = [ShipmentStatus::InTransit];
                }
                break;

            case ValidationType::Warehouse:
                $this->requireFrom($s, [ShipmentStatus::Warehouse]);
                $steps = [ShipmentStatus::Completed];
                break;

            default:
                throw new LogicException('Tipe validasi tidak dikenal.');
        }

        return [$destination, $steps, $skipPending];
    }

    /** Titik yang menjadi acuan geofence (null = tidak ada geofence). */
    private function resolveTarget(ValidationType $type, Shipment $s, ?ShipmentDestination $destination): ?array
    {
        if ($type === ValidationType::Warehouse) {
            $wh = $this->warehouseOf($s);

            return [
                'name' => $wh->name, 'lat' => $wh->latitude, 'lng' => $wh->longitude,
                'radius' => $wh->validation_radius ?: config('logitrack.gps.radius'),
            ];
        }

        if ($destination !== null && in_array($type, [ValidationType::Arrived, ValidationType::Unloaded], true)) {
            return [
                'name' => $destination->company_name, 'lat' => $destination->latitude, 'lng' => $destination->longitude,
                'radius' => $destination->validation_radius ?: config('logitrack.gps.radius'),
            ];
        }

        return null;
    }

    // ------------------------------------------------------------ helper

    private function requireFrom(Shipment $s, array $allowed): void
    {
        if (! in_array($s->status, $allowed, true)) {
            throw ShipmentRuleException::conflict(
                "Tahap ini tidak dapat dilakukan saat status pengiriman \"{$s->status->getLabel()}\". Muat ulang data pengiriman.",
                'invalid_status',
                [
                    'current_status' => $s->status->value,
                    'allowed_statuses' => array_map(fn ($x) => $x->value, $allowed),
                ],
            );
        }
    }

    /** Tujuan aktif = urutan terkecil yang belum selesai/dilewati. */
    private function currentDestination(Shipment $s, array $expected): ShipmentDestination
    {
        $d = $s->destinations()
            ->whereNotIn('status', [DestinationStatus::Completed->value, DestinationStatus::Skipped->value])
            ->orderBy('sequence')
            ->first();

        if (! $d || ! in_array($d->status, $expected, true)) {
            throw ShipmentRuleException::conflict(
                'Tujuan aktif tidak sesuai dengan tahap ini. Muat ulang data pengiriman.',
                'destination_mismatch',
                ['current_destination_id' => $d?->id],
            );
        }

        return $d;
    }

    private function warehouseOf(Shipment $s)
    {
        $wh = $s->warehouse;

        if (! $wh || ! $wh->hasCoordinates()) {
            throw ShipmentRuleException::conflict(
                'Warehouse belum ditetapkan atau belum memiliki koordinat. Hubungi admin.',
                'warehouse_missing',
            );
        }

        return $wh;
    }

    /** Satu-satunya tempat status berubah. Selalu lewat status machine + riwayat. */
    private function move(Shipment $s, ShipmentStatus $to, int $userId, string $note): void
    {
        $from = $s->status;
        $this->machine->assertTransition($from, $to);

        $s->status = $to;
        if ($to === ShipmentStatus::Completed) {
            $s->completed_at = now();
        }
        $s->save();

        ShipmentStatusHistory::create([
            'shipment_id' => $s->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'changed_by' => $userId,
            'note' => $note,
        ]);

        if ($to === ShipmentStatus::Completed) {
            $s->driver?->update(['status' => DriverStatus::Available]);
            $s->vehicle?->update(['status' => VehicleStatus::Ready]);
        }
    }

    private function noteFor(ValidationType $type, ShipmentStatus $step): string
    {
        return match (true) {
            $step === ShipmentStatus::NextDestination && $type === ValidationType::Unloaded
                => 'Otomatis: masih ada tujuan berikutnya',
            ($step === ShipmentStatus::Loading && $type === ValidationType::Loaded)
                || ($step === ShipmentStatus::Unloading && $type === ValidationType::Unloaded)
                => 'Otomatis: tahap proses tanpa validasi',
            default => 'Validasi '.$type->value,
        };
    }

    private function assertTimestamp(Carbon $captured, Carbon $received, Shipment $shipment, ValidationType $type, bool $queued = false): void
    {
        // Bukti dari antrean offline boleh lebih tua, dengan batas sendiri.
        $maxAge = (int) config($queued ? 'logitrack.gps.max_age_queued_seconds' : 'logitrack.gps.max_age_seconds');

        if ($captured->greaterThan($received->copy()->addSeconds(60))) {
            Log::warning('validation.timestamp_failed', [
                'shipment_id' => $shipment->id, 'type' => $type->value, 'reason' => 'future',
                'captured_at' => $captured->toIso8601String(),
            ]);

            throw ShipmentRuleException::rejected(
                'Jam perangkat Anda tidak sesuai. Perbaiki tanggal dan jam di pengaturan perangkat.',
                'timestamp_future',
            );
        }

        if ($captured->lessThan($received->copy()->subSeconds($maxAge))) {
            Log::warning('validation.timestamp_failed', [
                'shipment_id' => $shipment->id, 'type' => $type->value, 'reason' => 'too_old',
                'captured_at' => $captured->toIso8601String(), 'queued' => $queued,
            ]);

            $limit = $maxAge >= 3600
                ? sprintf('%d jam', (int) ceil($maxAge / 3600))
                : sprintf('%d menit', (int) ceil($maxAge / 60));

            throw ShipmentRuleException::rejected(
                "Foto dan lokasi sudah terlalu lama (lebih dari {$limit}). Ambil ulang.",
                'timestamp_too_old',
                ['max_age_seconds' => $maxAge],
            );
        }
    }

    private function assertAccuracy(float $accuracy, Shipment $shipment, ValidationType $type): void
    {
        $max = (float) config('logitrack.gps.max_accuracy');

        if ($accuracy > $max) {
            Log::warning('validation.gps_failed', [
                'shipment_id' => $shipment->id, 'type' => $type->value,
                'reason' => 'accuracy', 'accuracy' => $accuracy, 'max' => $max,
            ]);

            throw ShipmentRuleException::rejected(
                sprintf('Akurasi GPS terlalu buruk (±%d m, maksimal %d m). Pindah ke area terbuka lalu ambil ulang.',
                    (int) round($accuracy), (int) $max),
                'gps_accuracy_poor',
                ['accuracy' => $accuracy, 'max_accuracy' => $max],
            );
        }
    }
}