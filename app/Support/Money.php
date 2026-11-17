<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    public static function formatIdr(int $amount): string
    {
        $prefix = $amount < 0 ? '-Rp ' : 'Rp ';

        return $prefix.number_format(abs($amount), 0, ',', '.');
    }

    /**
     * Compare an integer Rupiah amount against a gateway string such as "150000" or "150000.00"
     * using exact decimal parsing rather than floating-point casts.
     */
    public static function matchesGatewayAmount(int $expectedRupiah, string $rawGrossAmount): bool
    {
        if ($expectedRupiah < 0) {
            return false;
        }

        if (preg_match('/^(\d+)(?:\.(0+))?$/', trim($rawGrossAmount), $matches) !== 1) {
            return false;
        }

        return ltrim($matches[1], '0') === ($expectedRupiah === 0 ? '' : (string) $expectedRupiah);
    }

    /**
     * Calculate chargeable shipping weight in grams using the greater of actual or volumetric weight.
     */
    public static function chargeableWeightGrams(
        int $actualWeightGrams,
        ?int $lengthCm = null,
        ?int $widthCm = null,
        ?int $heightCm = null,
    ): int {
        if ($actualWeightGrams < 0) {
            throw new InvalidArgumentException('Actual weight cannot be negative.');
        }

        if ($lengthCm === null || $widthCm === null || $heightCm === null) {
            return $actualWeightGrams;
        }

        if ($lengthCm <= 0 || $widthCm <= 0 || $heightCm <= 0) {
            return $actualWeightGrams;
        }

        $divisor = (int) config('commerce.shipping.volumetric_divisor', 6000);
        $volumetricKg = ($lengthCm * $widthCm * $heightCm) / max(1, $divisor);
        $volumetricGrams = (int) ceil($volumetricKg * 1000);

        return max($actualWeightGrams, $volumetricGrams);
    }
}
