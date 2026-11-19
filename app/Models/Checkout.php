<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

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
        'actor_scope',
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

    public static function resolveActorScope(?int $userId, ?string $guestTokenHash): string
    {
        if ($userId !== null) {
            return 'user:'.$userId;
        }

        if ($guestTokenHash !== null && trim($guestTokenHash) !== '') {
            return 'guest:'.trim($guestTokenHash);
        }

        throw new InvalidArgumentException('Checkout harus memiliki identitas pengguna atau guest token yang valid.');
    }

    protected static function booted(): void
    {
        static::creating(function (Checkout $checkout): void {
            if (! is_string($checkout->actor_scope) || $checkout->actor_scope === '') {
                $checkout->actor_scope = self::resolveActorScope(
                    $checkout->user_id !== null ? (int) $checkout->user_id : null,
                    $checkout->guest_token_hash,
                );
            }
        });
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
