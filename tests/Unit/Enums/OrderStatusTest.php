<?php

namespace Tests\Unit\Enums;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_valid_transitions_follow_state_machine(): void
    {
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::AWAITING_VERIFICATION));
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::PAID));
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::EXPIRED));
        $this->assertTrue(OrderStatus::PENDING->canTransitionTo(OrderStatus::CANCELLED));

        $this->assertTrue(OrderStatus::AWAITING_VERIFICATION->canTransitionTo(OrderStatus::PAID));
        $this->assertTrue(OrderStatus::AWAITING_VERIFICATION->canTransitionTo(OrderStatus::PENDING));
        $this->assertTrue(OrderStatus::AWAITING_VERIFICATION->canTransitionTo(OrderStatus::CANCELLED));

        $this->assertTrue(OrderStatus::PAID->canTransitionTo(OrderStatus::PACKED));
        $this->assertTrue(OrderStatus::PAID->canTransitionTo(OrderStatus::CANCELLED));
        $this->assertTrue(OrderStatus::PAID->canTransitionTo(OrderStatus::REFUNDED));

        $this->assertTrue(OrderStatus::PACKED->canTransitionTo(OrderStatus::SHIPPED));
        $this->assertTrue(OrderStatus::PACKED->canTransitionTo(OrderStatus::CANCELLED));
        $this->assertTrue(OrderStatus::PACKED->canTransitionTo(OrderStatus::REFUNDED));

        $this->assertTrue(OrderStatus::SHIPPED->canTransitionTo(OrderStatus::COMPLETED));
        $this->assertTrue(OrderStatus::SHIPPED->canTransitionTo(OrderStatus::REFUNDED));
    }

    public function test_illegal_jumps_and_final_state_transitions_are_blocked(): void
    {
        $this->assertFalse(OrderStatus::PENDING->canTransitionTo(OrderStatus::SHIPPED));
        $this->assertFalse(OrderStatus::PENDING->canTransitionTo(OrderStatus::COMPLETED));
        $this->assertFalse(OrderStatus::PAID->canTransitionTo(OrderStatus::SHIPPED));
        $this->assertFalse(OrderStatus::PAID->canTransitionTo(OrderStatus::COMPLETED));

        foreach ([OrderStatus::COMPLETED, OrderStatus::EXPIRED, OrderStatus::CANCELLED, OrderStatus::REFUNDED] as $final) {
            $this->assertTrue($final->isFinal());
            $this->assertFalse($final->canTransitionTo(OrderStatus::PAID));
            $this->assertFalse($final->canTransitionTo(OrderStatus::PENDING));
        }
    }

    public function test_stock_effect_helpers_match_warehouse_rules(): void
    {
        $this->assertTrue(OrderStatus::EXPIRED->releasesReservedStockFrom(OrderStatus::PENDING));
        $this->assertTrue(OrderStatus::CANCELLED->releasesReservedStockFrom(OrderStatus::PENDING));
        $this->assertTrue(OrderStatus::CANCELLED->releasesReservedStockFrom(OrderStatus::AWAITING_VERIFICATION));
        $this->assertTrue(OrderStatus::REFUNDED->releasesReservedStockFrom(OrderStatus::PAID));
        $this->assertTrue(OrderStatus::REFUNDED->releasesReservedStockFrom(OrderStatus::PACKED));

        // Shipped items already left warehouse physically; refund must not auto-restock.
        $this->assertFalse(OrderStatus::REFUNDED->releasesReservedStockFrom(OrderStatus::SHIPPED));
        $this->assertFalse(OrderStatus::EXPIRED->releasesReservedStockFrom(OrderStatus::PAID));

        $this->assertTrue(OrderStatus::SHIPPED->deductsPhysicalStockFrom(OrderStatus::PACKED));
        $this->assertFalse(OrderStatus::COMPLETED->deductsPhysicalStockFrom(OrderStatus::SHIPPED));
    }
}
