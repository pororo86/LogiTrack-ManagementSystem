<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class AppSettings
{
    private const CACHE_KEY = 'app_settings';

    public const DEFAULTS = [
        'company.name' => 'LogiTrack Logistics',
        'company.email' => '',
        'company.phone' => '',
        'company.address' => '',
        'notify.status_changed' => true,
        'notify.late' => true,
        'notify.daily_summary' => false,
    ];

    public static function all(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());

        return array_replace(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /** Hanya kunci yang dikenal (DEFAULTS) yang disimpan. */
    public static function setMany(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }
}