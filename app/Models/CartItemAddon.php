<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItemAddon extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'cart_item_id',
        'addon_option_id',
    ];

    public function cartItem(): BelongsTo
    {
        return $this->belongsTo(CartItem::class);
    }

    public function addonOption(): BelongsTo
    {
        return $this->belongsTo(ProductAddonOption::class, 'addon_option_id');
    }
}
