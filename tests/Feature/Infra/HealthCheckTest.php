<?php

namespace Tests\Feature\Infra;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_up_endpoint_is_healthy_when_dependencies_work(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_up_endpoint_fails_when_a_dependency_check_throws(): void
    {
        Event::listen(DiagnosingHealth::class, function () {
            throw new RuntimeException('dependensi mati');
        });

        $this->get('/up')->assertStatus(500);
    }
}