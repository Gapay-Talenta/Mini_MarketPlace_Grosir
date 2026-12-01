<?php

namespace App\Modules\Catalog\Services;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Service query lintas-toko yang SAH untuk katalog publik pembeli.
 *
 * Aturan Keamanan:
 * 1. Global scope 'tenant' di-bypass secara eksplisit dan terisolasi di class ini saja.
 * 2. Wajib menerapkan Filter Pengganti:
 *    - Hanya toko yang berstatus 'aktif'.
 *    - Produk berstatus 'arsip' tidak pernah ditampilkan ke publik.
 * 3. Eager loading eksplisit (store + prices) untuk mencegah N+1.
 */
final class PublicCatalogQuery
{
    /**
     * Mengambil seluruh produk aktif di marketplace publik (agregasi lintas toko).
     *
     * @return Collection<int, Product>
     */
    public function forMarketplace(?string $category = null): Collection
    {
        return Product::query()
            ->withoutGlobalScope('tenant')
            ->where('status', 'aktif')
            ->whereHas('store', function (Builder $query): void {
                $query->where('status', 'aktif');
            })
            ->when($category !== null, function (Builder $query) use ($category): void {
                $query->where('category', $category);
            })
            ->with([
                'store:id,name,slug',
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('price_type')->orderBy('min_qty'),
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * Mengambil satu produk aktif milik toko aktif untuk detail katalog publik.
     */
    public function findActiveProduct(int $productId): ?Product
    {
        return Product::query()
            ->withoutGlobalScope('tenant')
            ->where('id', $productId)
            ->where('status', 'aktif')
            ->whereHas('store', function (Builder $query): void {
                $query->where('status', 'aktif');
            })
            ->with(['store:id,name,slug', 'prices'])
            ->first();
    }

    /**
     * Mengambil katalog produk publik milik satu toko tertentu (halaman etalase toko).
     *
     * @return Collection<int, Product>
     */
    public function forStore(Store $store): Collection
    {
        if (! $store->isActive()) {
            return new Collection;
        }

        return Product::query()
            ->withoutGlobalScope('tenant')
            ->where('store_id', $store->id)
            ->where('status', 'aktif')
            ->with([
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('price_type')->orderBy('min_qty'),
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * Katalog publik paginated + pencarian + filter kategori & toko (anti N+1).
     * Produk berstatus 'habis' tetap ditampilkan dengan badge HABIS; 'arsip' disembunyikan.
     *
     * @return LengthAwarePaginator<int, Product>
     */
    public function browse(
        string $search = '',
        ?string $category = null,
        ?int $storeId = null,
        int $perPage = 16,
    ): LengthAwarePaginator {
        return Product::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('status', ['aktif', 'habis'])
            ->whereHas('store', function (Builder $query): void {
                $query->where('status', 'aktif');
            })
            ->when($storeId !== null, fn (Builder $query) => $query->where('store_id', $storeId))
            ->when($category !== null && $category !== '', fn (Builder $query) => $query->where('category', $category))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('store', fn (Builder $storeQ) => $storeQ->where('name', 'like', $like));
                });
            })
            ->with([
                'store:id,name,slug',
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('price_type')->orderBy('min_qty'),
            ])
            ->orderByRaw("CASE WHEN status = 'aktif' AND stock > 0 THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Daftar toko aktif untuk dropdown filter katalog publik.
     *
     * @return Collection<int, Store>
     */
    public function activeStores(): Collection
    {
        return Store::query()
            ->where('status', 'aktif')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);
    }

    /**
     * Mengambil detail satu produk publik (null bila arsip atau toko non-aktif).
     */
    public function findPublicProduct(int $productId): ?Product
    {
        return Product::query()
            ->withoutGlobalScope('tenant')
            ->whereKey($productId)
            ->whereIn('status', ['aktif', 'habis'])
            ->whereHas('store', function (Builder $query): void {
                $query->where('status', 'aktif');
            })
            ->with([
                'store:id,name,slug,description,status',
                'store.shippingRate:id,store_id,rate_per_kg',
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('price_type')->orderBy('min_qty'),
            ])
            ->first();
    }
}
