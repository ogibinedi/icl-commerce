<?php

namespace App\Http\Resources\V1;

use App\Http\Resources\V1\Concerns\FormatsPublicProduct;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class PublicProductDetailResource extends JsonResource
{
    use FormatsPublicProduct;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = $this->summarizeVariants($this->variants);
        $reviewsCount = (int) ($this->visible_reviews_count ?? 0);
        $ratingAvg = $reviewsCount > 0 && $this->visible_reviews_avg !== null
            ? round((float) $this->visible_reviews_avg, 1)
            : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'product_type' => $this->product_type->value,
            'requires_shipping' => (bool) $this->requires_shipping,
            'preorder_days' => $this->preorder_days,
            'description' => $this->description,
            'price_min' => $summary['min'],
            'price_max' => $summary['max'],
            'currency' => config('commerce.currency'),
            'in_stock' => $summary['in_stock'],
            'rating_avg' => $ratingAvg,
            'reviews_count' => $reviewsCount,
            'store' => new PublicStoreResource($this->whenLoaded('store')),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'specifications' => $this->whenLoaded('attributeValues', fn () => $this->attributeValues
                ->map(fn ($item) => [
                    'code' => $item->attribute?->code,
                    'name' => $item->attribute?->name,
                    'unit' => $item->attribute?->unit,
                    'value' => $item->option?->value ?? $item->text_value,
                ])
                ->values()),
            'variant_axes' => $this->buildVariantAxes(),
            'variants' => PublicProductVariantResource::collection($this->whenLoaded('variants')),
            'addon_groups' => ProductAddonGroupResource::collection($this->whenLoaded('addonGroups')),
            'images' => ProductImageResource::collection($this->whenLoaded('images')),
        ];
    }

    /**
     * @return list<array{code: string, name: string, options: list<array{code: string, value: string}>}>
     */
    private function buildVariantAxes(): array
    {
        $axes = [];

        foreach ($this->variants as $variant) {
            if (! $variant->relationLoaded('optionValues')) {
                continue;
            }

            foreach ($variant->optionValues as $ov) {
                $attr = $ov->attribute;
                $opt = $ov->option;
                if ($attr === null || $opt === null) {
                    continue;
                }

                if (! isset($axes[$attr->code])) {
                    $axes[$attr->code] = [
                        'code' => $attr->code,
                        'name' => $attr->name,
                        'options' => [],
                    ];
                }

                $axes[$attr->code]['options'][$opt->code] = [
                    'code' => $opt->code,
                    'value' => $opt->value,
                    'sort_order' => $opt->sort_order,
                ];
            }
        }

        return array_values(array_map(function (array $axis): array {
            $options = array_values($axis['options']);
            usort($options, fn (array $a, array $b) => $a['sort_order'] <=> $b['sort_order']);

            return [
                'code' => $axis['code'],
                'name' => $axis['name'],
                'options' => array_map(fn (array $opt) => [
                    'code' => $opt['code'],
                    'value' => $opt['value'],
                ], $options),
            ];
        }, $axes));
    }
}
