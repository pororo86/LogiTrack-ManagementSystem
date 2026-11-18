<?php

namespace Tests\Unit;

use App\Support\MapLinks;
use PHPUnit\Framework\TestCase;

class MapLinksTest extends TestCase
{
    public function test_street_view_link_uses_the_official_keyless_format(): void
    {
        $this->assertSame(
            'https://www.google.com/maps/@?api=1&map_action=pano&viewpoint=-6.126617%2C106.798412',
            MapLinks::streetView(-6.126617, 106.798412)
        );
    }

    public function test_heading_is_normalised_and_optional(): void
    {
        $this->assertStringContainsString('&heading=90', (string) MapLinks::streetView(-6.1, 106.8, 90.4));
        $this->assertStringContainsString('&heading=0', (string) MapLinks::streetView(-6.1, 106.8, 360.0));
        $this->assertStringContainsString('&heading=5', (string) MapLinks::streetView(-6.1, 106.8, 725.0));

        $this->assertStringNotContainsString('heading', (string) MapLinks::streetView(-6.1, 106.8, -1.0));
        $this->assertStringNotContainsString('heading', (string) MapLinks::streetView(-6.1, 106.8));
        $this->assertStringNotContainsString('heading', (string) MapLinks::streetView(-6.1, 106.8, NAN));
    }

    public function test_invalid_coordinates_produce_no_link(): void
    {
        $this->assertNull(MapLinks::streetView(null, 106.8));
        $this->assertNull(MapLinks::streetView(-6.1, null));
        $this->assertNull(MapLinks::streetView(91.0, 106.8));
        $this->assertNull(MapLinks::streetView(-6.1, 181.0));
        $this->assertNull(MapLinks::streetView(NAN, 106.8));
        $this->assertNull(MapLinks::pin(null, null));
    }

    public function test_decimal_separator_ignores_the_system_locale(): void
    {
        $previous = setlocale(LC_NUMERIC, '0');
        setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'de_DE', 'id_ID.UTF-8', 'id_ID');

        try {
            $this->assertStringContainsString(
                'viewpoint=-6.126617%2C106.798412',
                (string) MapLinks::streetView(-6.126617, 106.798412)
            );
        } finally {
            setlocale(LC_NUMERIC, $previous ?: 'C');
        }
    }

    public function test_pin_link_and_length_limit(): void
    {
        $this->assertSame(
            'https://www.google.com/maps/search/?api=1&query=-6.126617%2C106.798412',
            MapLinks::pin(-6.126617, 106.798412)
        );

        $this->assertLessThan(2048, strlen((string) MapLinks::streetView(-6.126617, 106.798412, 359.0)));
    }
}