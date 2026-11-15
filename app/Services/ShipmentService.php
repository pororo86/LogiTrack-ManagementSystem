<?php

namespace App\Services;

use App\Enums\ShipmentStatus;
use App\Enums\VehicleStatus;
use App\Enums\DriverStatus;
use App\Enums\FailureCategory;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Shipment;
use App\Models\ShipmentStatusHistory;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ShipmentService
{
    /** Relasi yang dimuat untuk respons detail. */
    public const DETAIL = ['driver.user', 'vehicle', 'warehouse', 'destinations'];

        public function __construct(
        private ShipmentNumberGenerator $numbers,
        private ShipmentStatusMachine $machine,
    ) {
    }

    /** Driver membuat shipment untuk dirinya sendiri (layar Set Pengiriman). */
    public function createForDriver(User $user, array $data): Shipment
    {
        $driver = $user->driver;

        $shipment = DB::transaction(function () use ($driver, $user, $data) {
            $this->assertNoActiveShipment($driver);

            $vehicleId = $this->resolveVehicle($driver, $data['vehicle_id'] ?? null);
            $destinations = $this->buildDestinations($data['destinations']);

            $shipment = $this->createWithUniqueNumber([
                'driver_id' => $driver->id,
                'vehicle_id' => $vehicleId,
                'warehouse_id' => $data['warehouse_id'] ?? $this->defaultWarehouseId(),
                'created_by' => $user->id,
                'status' => ShipmentStatus::Assigned,
                'return_to_warehouse' => $data['return_to_warehouse'] ?? false,
                'company_name' => $data['company_name'] ?? $driver->company_name,
                'cargo_type' => $data['cargo_type'] ?? null,
                'package_count' => $data['package_count'] ?? null,
                'total_weight_kg' => $data['total_weight_kg'] ?? null,
            ]);

            $this->appendDestinations($shipment, $destinations);
            $this->recordStatus($shipment, null, ShipmentStatus::Assigned, $user->id, 'Dibuat oleh driver');
            $this->audit($user->id, 'shipment.created_by_driver', $shipment);

            return $shipment;
        });
        ShipmentNotifier::assigned($shipment);
        Log::info('shipment.created', ['shipment' => $shipment->shipment_number, 'driver_id' => $driver->id]);

        return $shipment->load(self::DETAIL);
    }

    /** Driver mengambil shipment buatan admin lewat nomor pengiriman. */
    public function claim(User $user, string $number, ?int $vehicleId): Shipment
    {
        $driver = $user->driver;

                $claimed = false;

        $shipment = DB::transaction(function () use ($driver, $user, $number, $vehicleId, &$claimed) {
            $shipment = Shipment::whereRaw('LOWER(shipment_number) = ?', [mb_strtolower(trim($number))])
                ->lockForUpdate()
                ->first();

            if (! $shipment) {
                throw ValidationException::withMessages([
                    'shipment_number' => ['Nomor pengiriman tidak ditemukan.'],
                ]);
            }

            // Idempotent: klaim ulang oleh pemilik yang sama tidak error.
            if ($shipment->driver_id === $driver->id) {
                return $shipment;
            }
            if ($shipment->driver_id !== null) {
                throw new ConflictHttpException('Pengiriman ini sudah ditugaskan ke driver lain.');
            }
            if ($shipment->status !== ShipmentStatus::Draft) {
                throw new ConflictHttpException('Pengiriman ini tidak dapat diambil.');
            }

            $this->assertNoActiveShipment($driver);

            if (! $shipment->destinations()->exists()) {
                throw ValidationException::withMessages([
                    'shipment_number' => ['Pengiriman belum memiliki tujuan. Hubungi admin.'],
                ]);
            }

            $shipment->update([
                'driver_id' => $driver->id,
                'vehicle_id' => $this->resolveVehicle($driver, $vehicleId),
                'status' => ShipmentStatus::Assigned,
            ]);

            $this->recordStatus($shipment, ShipmentStatus::Draft, ShipmentStatus::Assigned, $user->id, 'Diambil driver');
            $this->audit($user->id, 'shipment.claimed', $shipment);
            $claimed = true;
            return $shipment;
        });

        if ($claimed) {
            ShipmentNotifier::assigned($shipment);
        }

        Log::info('shipment.claimed', ['shipment' => $shipment->shipment_number, 'driver_id' => $driver->id]);

        return $shipment->load(self::DETAIL);
    }

    public function update(Shipment $shipment, User $user, array $data): Shipment
    {
        $driver = $user->driver;
        $changes = Arr::only($data, [
            'return_to_warehouse', 'company_name', 'cargo_type', 'package_count', 'total_weight_kg', 'warehouse_id',
        ]);

        if (array_key_exists('vehicle_id', $data)) {
            $changes['vehicle_id'] = $this->resolveVehicle($driver, $data['vehicle_id']);
        }

        $shipment->update($changes);
        $this->audit($user->id, 'shipment.updated', $shipment, $shipment->getChanges());

        return $shipment->load(self::DETAIL);
    }

    /** Menambah tujuan di belakang urutan yang sudah ada. */
    public function addDestinations(Shipment $shipment, User $user, array $items): Shipment
    {
        $payloads = $this->buildDestinations($items);

        DB::transaction(function () use ($shipment, $user, $payloads) {
            // Kunci baris shipment supaya urutan tidak bentrok bila request datang bersamaan.
            Shipment::whereKey($shipment->id)->lockForUpdate()->first();

            $this->appendDestinations($shipment, $payloads);
            $this->audit($user->id, 'shipment.destinations_added', $shipment, ['count' => count($payloads)]);
        });

        return $shipment->load(self::DETAIL);
    }

        /** Admin membuat shipment draft (tanpa driver). Driver mengambilnya lewat nomor di aplikasi mobile. */
    public function createDraftByAdmin(User $admin, array $data): Shipment
    {
        $destinations = $this->buildDestinations($data['destinations']);

        $attributes = Arr::only($data, [
            'shipment_number', 'warehouse_id', 'return_to_warehouse',
            'cargo_type', 'package_count', 'total_weight_kg', 'eta_at',
        ]);
        $attributes['shipment_number'] ??= $this->numbers->next();
        $attributes['warehouse_id'] ??= $this->defaultWarehouseId();

        $shipment = DB::transaction(function () use ($admin, $attributes, $destinations) {
            $shipment = Shipment::create($attributes + [
                'status' => ShipmentStatus::Draft,
                'created_by' => $admin->id,
            ]);

            $this->appendDestinations($shipment, $destinations);
            $this->recordStatus($shipment, null, ShipmentStatus::Draft, $admin->id, 'Dibuat oleh admin');
            $this->audit($admin->id, 'shipment.created_by_admin', $shipment);

            return $shipment;
        });

        Log::info('shipment.created', ['shipment' => $shipment->shipment_number, 'by' => 'admin']);

        return $shipment->load(self::DETAIL);
    }

    /** Admin mengubah muatan dan estimasi tiba. */
    public function adminUpdate(Shipment $shipment, User $admin, array $data): Shipment
    {
        $shipment->update(Arr::only($data, [
            'eta_at', 'cargo_type', 'package_count', 'total_weight_kg',
            'warehouse_id', 'return_to_warehouse',
        ]));

        $this->audit($admin->id, 'shipment.updated_by_admin', $shipment, $shipment->getChanges());

        return $shipment->load(self::DETAIL);
    }

    /** Admin membatalkan shipment (lewat status machine). Driver dan kendaraan dibebaskan. */
    public function cancel(Shipment $shipment, User $admin, FailureCategory $category, string $reason): Shipment
    {
        $result = DB::transaction(function () use ($shipment, $admin, $category, $reason) {
            $locked = Shipment::whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $this->machine->assertTransition($from, ShipmentStatus::Cancelled);

            $locked->update([
                'status' => ShipmentStatus::Cancelled,
                'cancelled_reason' => $reason,
                'failure_category' => $category,
            ]);

            $this->recordStatus($locked, $from, ShipmentStatus::Cancelled, $admin->id, $reason);
            $this->audit($admin->id, 'shipment.cancelled', $locked, [
                'reason' => $reason, 'category' => $category->value,
            ]);

            $locked->driver?->update(['status' => DriverStatus::Available]);
            $locked->vehicle?->update(['status' => VehicleStatus::Ready]);

            return $locked;
        });

        Log::info('shipment.cancelled', ['shipment_id' => $result->id, 'category' => $category->value]);

        return $result->load(self::DETAIL);
    }

    // ---------------------------------------------------------------- helper

    /** Satu shipment aktif per driver. */
    private function assertNoActiveShipment(Driver $driver): void
    {
        $exists = Shipment::where('driver_id', $driver->id)
            ->whereNotIn('status', [ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value])
            ->exists();

        if ($exists) {
            throw new ConflictHttpException('Anda masih memiliki pengiriman aktif. Selesaikan terlebih dahulu.');
        }
    }

    private function resolveVehicle(Driver $driver, ?int $vehicleId): ?int
    {
        if ($vehicleId === null) {
            return $driver->vehicle_id;
        }

        $vehicle = Vehicle::findOrFail($vehicleId);

        if ($vehicle->id !== $driver->vehicle_id && $vehicle->status !== VehicleStatus::Ready) {
            throw ValidationException::withMessages([
                'vehicle_id' => ["Kendaraan {$vehicle->plate_number} sedang tidak tersedia."],
            ]);
        }

        if ($vehicle->id !== $driver->vehicle_id) {
            $driver->update(['vehicle_id' => $vehicle->id]);
        }

        return $vehicle->id;
    }

    private function defaultWarehouseId(): ?int
    {
        return Company::where('type', 'warehouse')->where('status', 'active')->value('id');
    }

    /** Ubah input Flutter menjadi data tujuan (salinan dari master atau titik dari peta). */
    private function buildDestinations(array $items): array
    {
        $out = [];

        foreach (array_values($items) as $i => $item) {
            if (! empty($item['company_id'])) {
                $company = Company::findOrFail($item['company_id']);

                if (! $company->hasCoordinates()) {
                    throw ValidationException::withMessages([
                        "destinations.$i.company_id" => ["{$company->name} belum memiliki koordinat. Hubungi admin."],
                    ]);
                }

                $out[] = [
                    'company_id' => $company->id,
                    'company_name' => $company->name,
                    'address' => $company->address,
                    'city' => $company->city,
                    'latitude' => $company->latitude,
                    'longitude' => $company->longitude,
                    'validation_radius' => $item['validation_radius'] ?? $company->validation_radius,
                ];
            } else {
                $out[] = [
                    'company_id' => null,
                    'company_name' => $item['company_name'],
                    'address' => $item['address'] ?? null,
                    'city' => $item['city'] ?? null,
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'validation_radius' => $item['validation_radius'] ?? config('logitrack.gps.radius'),
                ];
            }
        }

        return $out;
    }

    private function appendDestinations(Shipment $shipment, array $payloads): void
    {
        $sequence = (int) $shipment->destinations()->max('sequence');

        foreach ($payloads as $payload) {
            $shipment->destinations()->create($payload + ['sequence' => ++$sequence]);
        }
    }

    /**
     * Nomor dihitung dari nomor terakhir. Jika dua request menghasilkan nomor sama,
     * database menolak (unique) dan kita coba lagi. Transaksi bersarang = savepoint,
     * supaya transaksi luar di PostgreSQL tidak ikut rusak.
     */
    private function createWithUniqueNumber(array $attributes): Shipment
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => Shipment::create(
                    $attributes + ['shipment_number' => $this->numbers->next()]
                ));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    private function recordStatus(Shipment $shipment, ?ShipmentStatus $from, ShipmentStatus $to, ?int $userId, ?string $note): void
    {
        ShipmentStatusHistory::create([
            'shipment_id' => $shipment->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'changed_by' => $userId,
            'note' => $note,
        ]);
    }

    private function audit(?int $userId, string $action, Shipment $shipment, ?array $new = null): void
    {
        AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'auditable_type' => Shipment::class,
            'auditable_id' => $shipment->id,
            'new_values' => $new,
            'ip_address' => request()->ip(),
        ]);
    }
}