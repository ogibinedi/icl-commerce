<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Checkout extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'user_id',
        'guest_token_hash',
        'guest_access_token_hash',
        'idempotency_key',
        'request_hash',
        'grand_total',
        'customer_snapshot',
        'address_snapshot',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'grand_total' => 'integer',
            'customer_snapshot' => 'array',
            'address_snapshot' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
