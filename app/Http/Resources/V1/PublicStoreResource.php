<?php

namespace App\Http\Resources\V1;

use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Store
 */
class PublicStoreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'origin_destination_code' => $this->origin_destination_code,
            'address_line' => $this->address_line,
            'description' => $this->description,
            'announcement_text' => $this->announcement_text,
            'contact_email' => $this->contact_email,
            'active_products_count' => isset($this->active_products_count) ? (int) $this->active_products_count : null,
            'supports_pickup' => (bool) $this->supports_pickup,
        ];
    }
}
