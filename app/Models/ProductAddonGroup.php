<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductAddonGroup extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'name',
        'is_required',
        'selection_mode',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductAddonOption::class, 'addon_group_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
