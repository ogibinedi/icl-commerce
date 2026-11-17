<?php

namespace App\Support;

use App\Enums\StoreRole;
use App\Enums\StoreStatus;
use Illuminate\Http\Request;

final readonly class StoreContext
{
    public const REQUEST_KEY = 'icl.store_context';

    public const REQUEST_ROLE_KEY = 'icl.store_role';

    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public StoreStatus $status,
        public ?string $originDestinationCode,
        public bool $supportsPickup,
        public bool $isDefault,
    ) {}

    public static function fromRequest(Request $request): ?self
    {
        $context = $request->attributes->get(self::REQUEST_KEY);

        return $context instanceof self ? $context : null;
    }

    public static function roleFromRequest(Request $request): ?StoreRole
    {
        $role = $request->attributes->get(self::REQUEST_ROLE_KEY);

        return $role instanceof StoreRole ? $role : null;
    }
}
