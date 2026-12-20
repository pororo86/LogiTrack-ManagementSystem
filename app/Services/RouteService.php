<?php

namespace App\Services;

use App\Exceptions\RouteUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Rute jalan raya lewat OpenRouteService. Hanya service ini yang tahu penyedianya,
 * jadi pindah ke OSRM/Valhalla/Google cukup mengganti isi class ini.
 */
class RouteService
{
    /**
     * @return array<int, array{
     *     distance_m: float, duration_s: float, recommended: bool, points: array<int, array{0: float, 1: float}>
     * }> urut dari tercepat; indeks 0 = rekomendasi. Titik berformat [lat, lng].
     */
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng, bool $alternatives = true): array
    {
        $key = config('services.openrouteservice.key');
        if (! $key) {
            throw RouteUnavailableException::notConfigured();
        }

        // 4 desimal ≈ 11 m: posisi driver yang bergeser sedikit tetap memakai cache yang sama.
        $cacheKey = sprintf(
            'route:%s:%.4f,%.4f:%.4f,%.4f:%d',
            config('services.openrouteservice.profile'),
            $fromLat, $fromLng, $toLat, $toLng, $alternatives ? 1 : 0,
        );

        return Cache::remember(
            $cacheKey,
            max(0, (int) config('services.openrouteservice.cache_seconds')),
            fn () => $this->fetch($key, $fromLat, $fromLng, $toLat, $toLng, $alternatives),
        );
    }

    private function fetch(string $key, float $fromLat, float $fromLng, float $toLat, float $toLng, bool $alternatives): array
    {
        $body = [
            'coordinates' => [[$fromLng, $fromLat], [$toLng, $toLat]], // ORS memakai urutan [lng, lat]
            'language' => 'id',
            'instructions' => false,
            'geometry_simplify' => true,
        ];

        if ($alternatives) {
            $body['alternative_routes'] = ['target_count' => 3, 'share_factor' => 0.6, 'weight_factor' => 1.6];
        }

        $response = $this->send($key, $body);

        // Rute alternatif ditolak ORS untuk jarak tertentu: ulangi tanpa alternatif.
        if ($alternatives && $response->clientError() && $response->status() !== 401 && $response->status() !== 403 && $response->status() !== 429) {
            unset($body['alternative_routes']);
            $response = $this->send($key, $body);
        }

        if (! $response->successful()) {
            throw RouteUnavailableException::failed('HTTP '.$response->status());
        }

        return $this->parse($response->json() ?? []);
    }

    private function send(string $key, array $body)
    {
        $profile = config('services.openrouteservice.profile');
        $base = rtrim((string) config('services.openrouteservice.base_url'), '/');

        try {
            return $this->client($key)->post("{$base}/v2/directions/{$profile}/geojson", $body);
        } catch (ConnectionException $e) {
            throw RouteUnavailableException::failed('tidak bisa terhubung');
        }
    }

    private function client(string $key): PendingRequest
    {
        return Http::withHeaders(['Authorization' => $key])
            ->acceptJson()
            ->timeout(max(1, (int) config('services.openrouteservice.timeout')));
    }

    /** Ubah GeoJSON ORS menjadi daftar rute sederhana, tercepat lebih dulu. */
    public function parse(array $geojson): array
    {
        $routes = [];

        foreach ($geojson['features'] ?? [] as $feature) {
            $coords = $feature['geometry']['coordinates'] ?? [];
            if (count($coords) < 2) {
                continue;
            }

            $summary = $feature['properties']['summary'] ?? [];

            $routes[] = [
                'distance_m' => round((float) ($summary['distance'] ?? 0), 1),
                'duration_s' => round((float) ($summary['duration'] ?? 0), 1),
                'recommended' => false,
                'points' => array_map(
                    fn ($c) => [round((float) $c[1], 6), round((float) $c[0], 6)],
                    $coords,
                ),
            ];
        }

        usort($routes, fn ($a, $b) => $a['duration_s'] <=> $b['duration_s']);

        if ($routes) {
            $routes[0]['recommended'] = true;
        }

        return $routes;
    }
}
