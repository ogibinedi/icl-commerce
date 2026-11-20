<?php

namespace App\Http\Resources\V1;

use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes only public availability (never internal qty_on_hand / qty_reserved).
 *
 * @mixin ProductVariant
 */
class PublicProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availableStock = $this->relationLoaded('inventory') && $this->inventory !== null
            ? $this->inventory->availableQty()
            : 0;

        $options = $this->relationLoaded('optionValues')
            ? $this->optionValues
                ->filter(fn ($ov) => $ov->attribute !== null && $ov->option !== null)
                ->mapWithKeys(fn ($ov) => [$ov->attribute->code => $ov->option->code])
                ->all()
            : [];

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'is_default' => (bool) $this->is_default,
            'price' => $this->price,
            'currency' => config('commerce.currency'),
            'weight_grams' => $this->weight_grams,
            'length_cm' => $this->length_cm,
            'width_cm' => $this->width_cm,
            'height_cm' => $this->height_cm,
            'chargeable_weight_grams' => Money::chargeableWeightGrams(
                $this->weight_grams,
                $this->length_cm,
                $this->width_cm,
                $this->height_cm,
            ),
            'options' => $options,
            'attributes_snapshot' => $this->attributes_snapshot ?? [],
            'available_stock' => $availableStock,
            'in_stock' => $availableStock > 0,
        ];
    }
}
