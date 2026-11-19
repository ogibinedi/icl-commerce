<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'is_super_admin' => (bool) $this->is_super_admin,
            'is_active' => (bool) ($this->is_active ?? true),
            'store_memberships' => $this->whenLoaded('storeMemberships', fn () => $this->storeMemberships
                ->where('is_active', true)
                ->values()
                ->map(fn ($membership) => [
                    'store_id' => $membership->store_id,
                    'store_name' => $membership->relationLoaded('store') ? $membership->store?->name : null,
                    'store_slug' => $membership->relationLoaded('store') ? $membership->store?->slug : null,
                    'role' => $membership->role->value,
                ])),
            'orders_count' => $this->whenCounted('orders'),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
