<?php

namespace App\Models\Concerns;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Trait untuk model store-owned (dimiliki oleh satu toko grosir).
 *
 * 1. Global Scope: Otomatis membatasi query hanya untuk toko yang sedang aktif di TenantContext.
 * 2. Auto-Fill & Lock: Memaksa store_id mengikuti context aktif saat creating dan menolak mutasi
 *    store_id lintas tenant saat updating.
 * 3. Fail-Closed: Scope hanya memfilter jika context terisi (portal internal selalu mengisi context via SetTenantContext).
 *    Penulisan data tanpa context yang sah akan ditolak oleh constraint NOT NULL database.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        // 1. Tambahkan Global Scope 'tenant' pada query builder
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $context = app(TenantContext::class);

            if ($context->has()) {
                // qualifyColumn mencegah SQL ambiguous error saat join antar-tabel
                $builder->where($builder->qualifyColumn('store_id'), $context->id());
            }
        });

        // 2. Paksa store_id mengikuti TenantContext aktif saat creating agar tidak bisa di-override
        static::creating(function (Model $model): void {
            $context = app(TenantContext::class);

            if ($context->has()) {
                $model->setAttribute('store_id', $context->id());
            }
        });

        // 3. Cegah pemindahan kepemilikan record lintas tenant pada saat updating
        static::updating(function (Model $model): void {
            if ($model->isDirty('store_id')) {
                $originalStoreId = $model->getOriginal('store_id');
                $newStoreId = $model->getAttribute('store_id');

                if ($originalStoreId !== null && (int) $originalStoreId !== (int) $newStoreId) {
                    throw new RuntimeException('Perubahan store_id lintas tenant tidak diizinkan.');
                }
            }
        });
    }
}
