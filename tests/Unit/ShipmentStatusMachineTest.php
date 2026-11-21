<?php

namespace Tests\Unit;

use App\Enums\ShipmentStatus as S;
use App\Exceptions\ShipmentRuleException;
use App\Services\ShipmentStatusMachine;
use PHPUnit\Framework\TestCase;

class ShipmentStatusMachineTest extends TestCase
{
    public function test_normal_chain_is_allowed(): void
    {
        $m = new ShipmentStatusMachine;
        $chain = [S::Draft, S::Assigned, S::ReadyForLoading, S::Loading, S::Loaded, S::InTransit,
            S::Arrived, S::Unloading, S::Unloaded, S::NextDestination, S::InTransit, S::Arrived,
            S::Unloading, S::Unloaded, S::Warehouse, S::Completed];

        for ($i = 0; $i < count($chain) - 1; $i++) {
            $this->assertTrue($m->canTransition($chain[$i], $chain[$i + 1]), "{$chain[$i]->value} -> {$chain[$i + 1]->value}");
        }
    }

    public function test_jumps_and_backward_moves_are_rejected(): void
    {
        $m = new ShipmentStatusMachine;

        $this->assertFalse($m->canTransition(S::Draft, S::Completed));
        $this->assertFalse($m->canTransition(S::Draft, S::Unloaded));
        $this->assertFalse($m->canTransition(S::Completed, S::Loading));
        $this->assertFalse($m->canTransition(S::Assigned, S::Loaded));
        $this->assertFalse($m->canTransition(S::InTransit, S::Completed));
        $this->assertFalse($m->canTransition(S::Arrived, S::InTransit));

        $this->expectException(ShipmentRuleException::class);
        $m->assertTransition(S::Draft, S::Completed);
    }

    public function test_cancel_allowed_until_final(): void
    {
        $m = new ShipmentStatusMachine;

        $this->assertTrue($m->canTransition(S::InTransit, S::Cancelled));
        $this->assertTrue($m->canTransition(S::Draft, S::Cancelled));
        $this->assertFalse($m->canTransition(S::Completed, S::Cancelled));
        $this->assertFalse($m->canTransition(S::Cancelled, S::Cancelled));
    }
}