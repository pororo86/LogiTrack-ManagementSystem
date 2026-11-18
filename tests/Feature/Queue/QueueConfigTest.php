<?php

namespace Tests\Feature\Queue;

use App\Jobs\GenerateShipmentReport;
use App\Jobs\ProcessShipmentPhoto;
use App\Jobs\QueueSmokeJob;
use App\Jobs\SendShipmentNotification;
use App\Models\ReportExport;
use App\Models\ValidationPhoto;
use ReflectionClass;
use Tests\TestCase;

class QueueConfigTest extends TestCase
{
    public function test_retry_after_is_longer_than_every_job_timeout(): void
    {
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        foreach ([ProcessShipmentPhoto::class, SendShipmentNotification::class, GenerateShipmentReport::class] as $class) {
            $timeout = (new ReflectionClass($class))->getDefaultProperties()['timeout'];

            $this->assertGreaterThan(
                $timeout,
                $retryAfter,
                "retry_after ({$retryAfter}) harus lebih besar dari timeout job {$class} ({$timeout}); "
                .'bila tidak, job yang lambat dikerjakan dua kali.'
            );
        }
    }

    public function test_jobs_are_routed_to_the_expected_queues(): void
    {
        $this->assertSame('high', (new SendShipmentNotification('assigned', 1))->queue);
        $this->assertSame('default', (new ProcessShipmentPhoto(new ValidationPhoto))->queue);
        $this->assertSame('default', (new QueueSmokeJob)->queue);
        $this->assertSame('low', (new GenerateShipmentReport(new ReportExport))->queue);
    }

    public function test_notification_jobs_are_tagged_for_searching(): void
    {
        $tags = (new SendShipmentNotification('arrived', 42))->tags();

        $this->assertContains('shipment:42', $tags);
        $this->assertContains('event:arrived', $tags);
    }
}