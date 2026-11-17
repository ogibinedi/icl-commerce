<?php

namespace App\Enums;

enum ProductType: string
{
    case PHYSICAL = 'physical';
    case DIGITAL = 'digital';
    case PREORDER = 'preorder';

    public function requiresShipping(): bool
    {
        return match ($this) {
            self::PHYSICAL, self::PREORDER => true,
            self::DIGITAL => false,
        };
    }

    public function tracksInventory(): bool
    {
        return true;
    }

    public function label(): string
    {
        return match ($this) {
            self::PHYSICAL => 'Produk Fisik',
            self::DIGITAL => 'Produk Digital',
            self::PREORDER => 'Pre-Order',
        };
    }
}
