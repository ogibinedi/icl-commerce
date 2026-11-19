<?php

namespace App\Models;

use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'checkout_id',
        'external_order_id',
        'provider',
        'method',
        'status',
        'needs_review',
        'review_reason',
        'gross_amount',
        'snap_token',
        'redirect_url',
        'proof_path',
        'verified_by',
        'verified_at',
        'payload',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => PaymentProvider::class,
            'status' => PaymentStatus::class,
            'needs_review' => 'boolean',
            'gross_amount' => 'integer',
            'verified_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }
}
