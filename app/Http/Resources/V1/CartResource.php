<?php

namespace App\Http\Resources\V1;

use App\Models\Cart;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cart
 */
class CartResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public static function emptyPayload(): array
    {
        return [
            'id' => null,
            'currency' => config('commerce.currency', 'IDR'),
            'total_items' => 0,
            'total_qty' => 0,
            'total_weight_grams' => 0,
            'subtotal' => 0,
            'is_checkout_ready' => false,
            'stores' => [],
            'items' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resolvedItems = CartItemResource::collection($this->items)->resolve($request);

        $totalQty = 0;
        $totalWeightGrams = 0;
        $subtotal = 0;
        $allInStock = count($resolvedItems) > 0;

        /** @var array<int, array<string, mixed>> $storesMap */
        $storesMap = [];

        foreach ($resolvedItems as $item) {
            $qty = (int) $item['qty'];
            $lineSubtotal = (int) $item['subtotal'];
            $lineWeight = (int) $item['total_weight_grams'];

            $totalQty += $qty;
            $totalWeightGrams += $lineWeight;
            $subtotal += $lineSubtotal;

            if (! (bool) $item['in_stock']) {
                $allInStock = false;
            }

            $storeData = $item['store'];
            $storeId = is_array($storeData) ? (int) $storeData['id'] : 0;

            if (! isset($storesMap[$storeId])) {
                $storesMap[$storeId] = [
                    'store' => $storeData,
                    'subtotal' => 0,
                    'total_qty' => 0,
                    'total_weight_grams' => 0,
                    'items' => [],
                ];
            }

            $storesMap[$storeId]['subtotal'] += $lineSubtotal;
            $storesMap[$storeId]['total_qty'] += $qty;
            $storesMap[$storeId]['total_weight_grams'] += $lineWeight;
            $storesMap[$storeId]['items'][] = $item;
        }

        ksort($storesMap, SORT_NUMERIC);

        return [
            'id' => $this->id,
            'currency' => config('commerce.currency', 'IDR'),
            'total_items' => count($resolvedItems),
            'total_qty' => $totalQty,
            'total_weight_grams' => $totalWeightGrams,
            'subtotal' => $subtotal,
            'is_checkout_ready' => $allInStock,
            'stores' => array_values($storesMap),
            'items' => $resolvedItems,
        ];
    }
}
