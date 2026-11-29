<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * Model Produk Grosir.
 *
 * @property int $id
 * @property int $store_id
 * @property string $name
 * @property string $category
 * @property string $sales_unit
 * @property string|null $description
 * @property string|null $photo_path
 * @property int $weight_gram
 * @property int $stock
 * @property string $status
 */
class Product extends Model
{
    use BelongsToTenant;

    public const MAX_WHOLESALE_TIERS = 4;

    /**
     * Daftar kategori tetap global (sesuai draft §2).
     *
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'bahan_pangan' => 'Bahan Pangan',
        'minuman' => 'Minuman',
        'alat_tulis' => 'Alat Tulis',
        'kebersihan' => 'Kebersihan',
        'rumah_tangga' => 'Rumah Tangga',
        'lainnya' => 'Lainnya',
    ];

    /**
     * Daftar satuan jual tetap global (sesuai draft §2).
     *
     * @var array<string, string>
     */
    public const SALES_UNITS = [
        'pcs' => 'Pcs',
        'kardus' => 'Kardus',
        'karung' => 'Karung',
        'pack' => 'Pack',
        'rim' => 'Rim',
        'kg' => 'Kg',
        'liter' => 'Liter',
    ];

    /**
     * Status produk yang diizinkan.
     *
     * @var array<string, string>
     */
    public const STATUSES = [
        'aktif' => 'Aktif',
        'habis' => 'Habis',
        'arsip' => 'Arsip',
    ];

    protected $fillable = [
        'store_id',
        'name',
        'category',
        'sales_unit',
        'description',
        'photo_path',
        'weight_gram',
        'stock',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'weight_gram' => 'integer',
            'stock' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * Harga normal (satuan dasar) milik produk.
     *
     * @return HasOne<ProductPrice, $this>
     */
    public function normalPrice(): HasOne
    {
        return $this->hasOne(ProductPrice::class)->where('price_type', 'normal');
    }

    /**
     * Daftar tier harga grosir terurut menaik berdasarkan min_qty.
     *
     * @return HasMany<ProductPrice, $this>
     */
    public function wholesaleTiers(): HasMany
    {
        return $this->hasMany(ProductPrice::class)
            ->where('price_type', 'grosir')
            ->orderBy('min_qty');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * URL publik foto produk (WebP di disk public), atau null bila belum ada.
     */
    public function photoUrl(): ?string
    {
        if ($this->photo_path === null || $this->photo_path === '') {
            return null;
        }

        return Storage::disk('public')->url($this->photo_path);
    }

    /**
     * Predikat apakah produk dapat dibeli saat ini.
     */
    public function isSellable(): bool
    {
        return $this->status === 'aktif' && $this->stock > 0;
    }

    /**
     * Scope produk yang layak jual (status aktif dan stok > 0).
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSellable(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), 'aktif')
            ->where($this->qualifyColumn('stock'), '>', 0);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function salesUnitLabel(): string
    {
        return self::SALES_UNITS[$this->sales_unit] ?? $this->sales_unit;
    }
}
