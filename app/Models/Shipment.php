<?php

namespace App\Models;

use App\Enums\FailureCategory;
use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'shipment_number', 'driver_id', 'vehicle_id', 'warehouse_id', 'created_by',
        'status', 'return_to_warehouse', 'company_name', 'cargo_type', 'package_count',
        'total_weight_kg', 'eta_at', 'start_time', 'completed_at',
        'cancelled_reason', 'failure_category',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'failure_category' => FailureCategory::class,
            'return_to_warehouse' => 'boolean',
            'eta_at' => 'datetime',
            'start_time' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'warehouse_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function destinations(): HasMany
    {
        return $this->hasMany(ShipmentDestination::class)->orderBy('sequence');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ShipmentStatusHistory::class)->latest('created_at');
    }

    public function validations(): HasMany
    {
        return $this->hasMany(ShipmentValidation::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNotIn('status', [
            ShipmentStatus::Draft->value,
            ShipmentStatus::Completed->value,
            ShipmentStatus::Cancelled->value,
        ]);
    }

    /** Filter sesuai label di layar Riwayat Flutter. */
    public function scopeDisplayStatus(Builder $q, string $label): Builder
    {
        $final = [ShipmentStatus::Completed->value, ShipmentStatus::Cancelled->value];

        return match ($label) {
            'Selesai' => $q->where('status', ShipmentStatus::Completed->value),
            'Gagal' => $q->where('status', ShipmentStatus::Cancelled->value),
            'Terlambat' => $q->whereNotIn('status', $final)
                ->whereNotNull('eta_at')
                ->where('eta_at', '<', now()),
            'Berjalan' => $q->whereNotIn('status', $final)
                ->where(fn ($w) => $w->whereNull('eta_at')->orWhere('eta_at', '>=', now())),
            default => $q,
        };
    }

    /** "Terlambat" dihitung, bukan disimpan. */
    public function getIsLateAttribute(): bool
    {
        return $this->eta_at !== null
            && ! $this->status->isFinal()
            && $this->eta_at->isPast();
    }

    /** Label ringkas untuk chip status di Flutter. */
    public function getDisplayStatusAttribute(): string
    {
        return match (true) {
            $this->status === ShipmentStatus::Completed => 'Selesai',
            $this->status === ShipmentStatus::Cancelled => 'Gagal',
            $this->status === ShipmentStatus::Draft => 'Menunggu',
            $this->is_late => 'Terlambat',
            default => 'Berjalan',
        };
    }
}