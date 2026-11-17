<?php

namespace App\Enums;

enum StoreRole: string
{
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case STAFF = 'staff';

    public function canManageMembers(): bool
    {
        return $this === self::OWNER;
    }

    public function canManageCatalog(): bool
    {
        return in_array($this, [self::OWNER, self::ADMIN, self::STAFF], true);
    }

    public function canManageOrders(): bool
    {
        return in_array($this, [self::OWNER, self::ADMIN, self::STAFF], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::OWNER => 'Pemilik Toko',
            self::ADMIN => 'Admin Toko',
            self::STAFF => 'Staf Toko',
        };
    }
}
