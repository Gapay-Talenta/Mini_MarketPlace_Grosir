<?php

namespace App\Models;

use Database\Factories\StoreApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Model Pengajuan Mitra Toko Grosir (Self-Service Onboarding menunggu persetujuan Admin Hub).
 *
 * @property int $id
 * @property string $store_name
 * @property string $store_slug
 * @property string|null $description
 * @property string $pic_name
 * @property string $pic_email
 * @property string $pic_phone
 * @property string $bank_name
 * @property string $account_holder_name
 * @property string $account_number_encrypted
 * @property string $account_last4
 * @property string $status
 * @property string|null $rejection_reason
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property int|null $approved_store_id
 */
class StoreApplication extends Model
{
    /** @use HasFactory<StoreApplicationFactory> */
    use HasFactory;

    protected $fillable = [
        'store_name',
        'store_slug',
        'description',
        'pic_name',
        'pic_email',
        'pic_phone',
        'bank_name',
        'account_holder_name',
        'account_number_encrypted',
        'account_last4',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
        'approved_store_id',
    ];

    /**
     * Sembunyikan nomor rekening terenkripsi saat serialisasi model ke array/JSON.
     *
     * @var list<string>
     */
    protected $hidden = [
        'account_number_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'account_number_encrypted' => 'encrypted',
            'reviewed_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function approvedStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'approved_store_id');
    }
}
