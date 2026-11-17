<?php

namespace App\Models;

use App\Enums\AttributeInputType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogAttribute extends Model
{
    protected $table = 'attributes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'input_type',
        'unit',
        'is_variant',
        'is_filterable',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_type' => AttributeInputType::class,
            'is_variant' => 'boolean',
            'is_filterable' => 'boolean',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(AttributeOption::class, 'attribute_id')->orderBy('sort_order');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_attributes', 'attribute_id', 'category_id')
            ->withPivot(['is_required', 'sort_order'])
            ->withTimestamps();
    }
}
