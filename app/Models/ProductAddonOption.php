<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAddonOption extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'addon_group_id',
        'linked_variant_id',
        'label',
        'condition_label',
        'price',
        'weight_grams',
        'is_default',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'weight_grams' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProductAddonGroup::class, 'addon_group_id');
    }

    public function linkedVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'linked_variant_id');
    }
}
