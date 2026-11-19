<?php

namespace App\Models;

use App\Enums\StoreStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'status',
        'origin_destination_code',
        'address_line',
        'description',
        'announcement_text',
        'phone',
        'contact_email',
        'supports_pickup',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StoreStatus::class,
            'supports_pickup' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(StoreMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_members')
            ->withPivot(['role', 'is_active'])
            ->withTimestamps();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
