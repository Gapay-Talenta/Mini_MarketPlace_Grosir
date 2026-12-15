<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Model Pembayaran Gabungan Order.
 *
 * @property int $id
 * @property int $order_id
 * @property string $provider
 * @property int $amount
 * @property string $status
 * @property Carbon|null $settled_at
 */
class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'provider',
        'amount',
        'status',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'settled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    /**
     * @return HasOne<PaymentAttempt, $this>
     */
    public function latestAttempt(): HasOne
    {
        return $this->hasOne(PaymentAttempt::class)->latestOfMany('attempt_no');
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function isSettled(): bool
    {
        return $this->status === 'settled';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
