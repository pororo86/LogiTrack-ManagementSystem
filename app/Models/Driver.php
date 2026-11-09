<?php

namespace App\Models;

use App\Enums\DriverStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Driver extends Model
{
    use SoftDeletes;

        protected $fillable = ['user_id', 'driver_code', 'phone', 'company_name', 'vehicle_id', 'status', 'last_seen_at'];

    protected function casts(): array
    {
        return [
            'status' => DriverStatus::class,
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function latestLocation(): HasOne
    {
        return $this->hasOne(DriverLocation::class)->latestOfMany('recorded_at');
    }

        /** Driver dianggap stale bila tidak ada kabar melebihi batas di config. */
    public function getIsStaleAttribute(): bool
    {
        return $this->last_seen_at === null
            || $this->last_seen_at->lt(now()->subSeconds((int) config('logitrack.driver_stale_after_seconds')));
    }
}