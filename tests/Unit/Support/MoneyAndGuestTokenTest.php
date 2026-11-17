<?php

namespace Tests\Unit\Support;

use App\Support\GuestToken;
use App\Support\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyAndGuestTokenTest extends TestCase
{
    public function test_formats_rupiah_consistently(): void
    {
        $this->assertSame('Rp 0', Money::formatIdr(0));
        $this->assertSame('Rp 150.000', Money::formatIdr(150000));
        $this->assertSame('-Rp 25.000', Money::formatIdr(-25000));
    }

    public function test_gateway_amount_comparison_avoids_float_errors(): void
    {
        $this->assertTrue(Money::matchesGatewayAmount(150000, '150000.00'));
        $this->assertTrue(Money::matchesGatewayAmount(150000, '150000'));
        $this->assertTrue(Money::matchesGatewayAmount(0, '0.00'));
        $this->assertTrue(Money::matchesGatewayAmount(999999999, '00999999999.00'));

        $this->assertFalse(Money::matchesGatewayAmount(150000, '150000.50'));
        $this->assertFalse(Money::matchesGatewayAmount(150000, '149999.00'));
        $this->assertFalse(Money::matchesGatewayAmount(150000, '-150000.00'));
        $this->assertFalse(Money::matchesGatewayAmount(150000, 'invalid'));
        $this->assertFalse(Money::matchesGatewayAmount(-1, '1.00'));
    }

    public function test_chargeable_weight_picks_greater_of_actual_or_volumetric(): void
    {
        $this->assertSame(500, Money::chargeableWeightGrams(500));
        $this->assertSame(500, Money::chargeableWeightGrams(500, 10, 10, 10));
        $this->assertSame(1500, Money::chargeableWeightGrams(400, 30, 20, 15));

        $this->expectException(InvalidArgumentException::class);
        Money::chargeableWeightGrams(-10);
    }

    public function test_guest_token_generation_validation_and_hashing(): void
    {
        $token = GuestToken::generate();

        $this->assertTrue(GuestToken::isValid($token));
        $this->assertFalse(GuestToken::isValid('not-a-uuid'));
        $this->assertFalse(GuestToken::isValid(''));
        $this->assertFalse(GuestToken::isValid(null));

        $this->assertSame(64, strlen(GuestToken::hash($token)));
        $this->assertSame(GuestToken::hash($token), GuestToken::hash($token));
    }
}
