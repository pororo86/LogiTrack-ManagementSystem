<?php

namespace App\Support;

/**
 * Pembuat tautan peta. Memakai Google Maps URLs: gratis dan TANPA kunci API.
 * Tautan dibuka di tab baru; tidak ada permintaan ke Google sebelum diklik.
 */
final class MapLinks
{
    private const BASE = 'https://www.google.com/maps/';

    /** Street View di titik itu. $heading = arah pandang dalam derajat dari utara (opsional). */
    public static function streetView(?float $lat, ?float $lng, ?float $heading = null): ?string
    {
        if (! self::valid($lat, $lng)) {
            return null;
        }

        $query = ['api' => 1, 'map_action' => 'pano', 'viewpoint' => self::pair($lat, $lng)];

        if ($heading !== null && is_finite($heading) && $heading >= 0) {
            $query['heading'] = ((int) round($heading)) % 360;
        }

        return self::BASE.'@?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Pin biasa di peta Google (melihat lokasi tanpa Street View). */
    public static function pin(?float $lat, ?float $lng): ?string
    {
        if (! self::valid($lat, $lng)) {
            return null;
        }

        return self::BASE.'search/?'.http_build_query(
            ['api' => 1, 'query' => self::pair($lat, $lng)],
            '',
            '&',
            PHP_QUERY_RFC3986
        );
    }

    private static function valid(?float $lat, ?float $lng): bool
    {
        return $lat !== null && $lng !== null
            && is_finite($lat) && is_finite($lng)
            && abs($lat) <= 90 && abs($lng) <= 180;
    }

    /** "%F" tidak terpengaruh locale sistem, jadi pemisah desimal selalu titik. */
    private static function pair(float $lat, float $lng): string
    {
        return sprintf('%.6F,%.6F', $lat, $lng);
    }
}