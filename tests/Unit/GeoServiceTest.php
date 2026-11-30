<?php

namespace Tests\Unit;

use App\Services\GeoService;
use PHPUnit\Framework\TestCase;

class GeoServiceTest extends TestCase
{
    public function test_example_coordinates_are_about_40_meters_apart(): void
    {
        $d = (new GeoService)->distanceMeters(-6.201232, 106.816456, -6.201500, 106.816700);

        $this->assertGreaterThan(38, $d);
        $this->assertLessThan(42, $d);
    }

    public function test_same_point_is_zero(): void
    {
        $this->assertEqualsWithDelta(0.0, (new GeoService)->distanceMeters(-6.2, 106.8, -6.2, 106.8), 0.001);
    }

    public function test_one_degree_of_latitude_is_about_111_km(): void
    {
        $this->assertEqualsWithDelta(111195, (new GeoService)->distanceMeters(0, 106.8, 1, 106.8), 200);
    }

    public function test_distance_is_symmetric_and_plausible_between_pluit_and_the_warehouse(): void
    {
        $geo = new GeoService;

        $there = $geo->distanceMeters(-6.1266, 106.7984, -6.3070, 107.1720);
        $back = $geo->distanceMeters(-6.3070, 107.1720, -6.1266, 106.7984);

        $this->assertEqualsWithDelta($there, $back, 0.001);
        $this->assertGreaterThan(44000, $there);   // sekitar 46 km
        $this->assertLessThan(48000, $there);
    }

    public function test_a_degree_of_longitude_shrinks_with_latitude(): void
    {
        $geo = new GeoService;

        $this->assertEqualsWithDelta(111195, $geo->distanceMeters(0, 106.0, 0, 107.0), 200);
        $this->assertEqualsWithDelta(55597, $geo->distanceMeters(60, 10.0, 60, 11.0), 100);
    }

    public function test_crossing_the_antimeridian_takes_the_short_way(): void
    {
        $d = (new GeoService)->distanceMeters(0, 179.9, 0, -179.9);

        $this->assertEqualsWithDelta(22239, $d, 100);   // 0,2 derajat, bukan 359,8
    }

    public function test_one_meter_is_measured_as_about_one_meter(): void
    {
        $d = (new GeoService)->distanceMeters(-6.2, 106.8, -6.2 + 1 / 111195, 106.8);

        $this->assertEqualsWithDelta(1.0, $d, 0.05);
    }

    public function test_antipodal_points_never_produce_nan(): void
    {
        $d = (new GeoService)->distanceMeters(0, 0, 0, 180);

        $this->assertFalse(is_nan($d));
        $this->assertEqualsWithDelta(20015087, $d, 50);   // setengah keliling bumi
    }
}