<?php

namespace App\Http\Resources\V1;

use App\Models\StoreMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StoreMember
 */
class StoreMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'user_id' => $this->user_id,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            'is_active' => (bool) $this->is_active,
            'user' => $this->whenLoaded('user', fn (): ?array => $this->user !== null ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
                'is_active' => (bool) ($this->user->is_active ?? true),
            ] : null),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
