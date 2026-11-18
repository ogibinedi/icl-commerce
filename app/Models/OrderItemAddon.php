<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemAddon extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_item_id',
        'addon_option_id',
        'linked_variant_id',
        'group_name_snapshot',
        'label_snapshot',
        'condition_label_snapshot',
        'sku_snapshot',
        'price_snapshot',
        'weight_grams_snapshot',
        'qty',
        'subtotal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_snapshot' => 'integer',
            'weight_grams_snapshot' => 'integer',
            'qty' => 'integer',
            'subtotal' => 'integer',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function addonOption(): BelongsTo
    {
        return $this->belongsTo(ProductAddonOption::class, 'addon_option_id');
    }

    public function linkedVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'linked_variant_id');
    }
}
