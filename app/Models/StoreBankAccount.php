<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Rekening Bank Toko.
 *
 * @property int $id
 * @property int $store_id
 * @property string $bank_name
 * @property string $account_number_encrypted
 * @property string $account_last4
 * @property string $account_holder_name
 * @property string $status
 */
class StoreBankAccount extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'store_id',
        'bank_name',
        'account_number_encrypted',
        'account_last4',
        'account_holder_name',
        'status',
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
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
