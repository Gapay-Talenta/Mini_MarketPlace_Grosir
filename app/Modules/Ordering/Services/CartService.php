<?php

namespace App\Modules\Ordering\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Services\WholesalePriceResolver;
use App\Modules\Ordering\Data\CartLine;
use App\Modules\Ordering\Data\CartStoreGroup;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CartException;
use DomainException;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * Service keranjang multi-toko di Redis yang terikat penuh pada akun pembeli login (user_id).
 *
 * Prinsip keamanan & arsitektur:
 * - Key Redis: `cart:user:{userId}` dengan TTL eksplisit 24 jam (diperpanjang tiap mutasi via SETEX).
 * - Seluruh operasi tulis dilindungi Redis distributed lock singkat (cegah race condition 2 tab).
 * - Redis hanya menyimpan identitas + kuantitas + metadata informatif (tanpa serialisasi Eloquent).
 * - Harga tier grosir, ketersediaan produk/toko, stok, dan tarif ongkir selalu direvalidasi ulang
 *   dari MariaDB saat `view()` dipanggil.
 *
 * @phpstan-type CartRedisItem array{
 *     product_id: int,
 *     store_id: int,
 *     quantity: int,
 *     unit_price_at_add: int,
 *     product_name_at_add: string,
 *     sales_unit_at_add: string,
 *     store_name_at_add: string,
 *     store_slug_at_add: string
 * }
 */
final class CartService
{
    private const KEY_PREFIX = 'cart:user:';

    private const TTL_SECONDS = 86400; // 24 jam

    private const MAX_LINES = 50;

    private const LOCK_SECONDS = 5;

    private const LOCK_WAIT_SECONDS = 3;

    public function __construct(
        private readonly WholesalePriceResolver $priceResolver,
    ) {}

    /**
     * Key Redis deterministik milik satu akun pembeli.
     */
    public function keyForUser(User|int $user): string
    {
        $userId = $user instanceof User ? (int) $user->getKey() : $user;

        return self::KEY_PREFIX.$userId;
    }

    /**
     * Menambahkan produk ke keranjang user (menggabungkan qty bila produk sudah ada).
     */
    public function add(User $user, int $productId, int $quantity = 1): void
    {
        if ($quantity < 1) {
            throw CartException::invalidQuantity();
        }

        $product = $this->findOrderableProduct($productId);

        if (! $product instanceof Product || ! $product->store instanceof Store) {
            throw CartException::productNotOrderable();
        }

        if ($product->stock < 1) {
            throw CartException::soldOut();
        }

        $this->withUserLock($user, function () use ($user, $product, $quantity): void {
            $items = $this->load($user);
            $existingQty = isset($items[$product->id]) ? $items[$product->id]['quantity'] : 0;

            if (! isset($items[$product->id]) && count($items) >= self::MAX_LINES) {
                throw CartException::tooManyLines(self::MAX_LINES);
            }

            $newQty = $existingQty + $quantity;

            if ($newQty > $product->stock) {
                throw CartException::insufficientStock($product->stock, $product->sales_unit);
            }

            try {
                $resolved = $this->priceResolver->resolve($product, $newQty);
            } catch (DomainException) {
                throw CartException::productNotOrderable();
            }

            /** @var Store $store */
            $store = $product->store;

            $items[$product->id] = [
                'product_id' => $product->id,
                'store_id' => $product->store_id,
                'quantity' => $newQty,
                'unit_price_at_add' => $resolved->unitPrice,
                'product_name_at_add' => $product->name,
                'sales_unit_at_add' => $product->sales_unit,
                'store_name_at_add' => $store->name,
                'store_slug_at_add' => $store->slug,
            ];

            $this->persist($user, $items);
        });
    }

    /**
     * Mengatur kuantitas item tertentu di keranjang. Qty <= 0 akan menghapus baris.
     */
    public function setQuantity(User $user, int $productId, int $quantity): void
    {
        $this->withUserLock($user, function () use ($user, $productId, $quantity): void {
            $items = $this->load($user);

            if (! isset($items[$productId])) {
                return;
            }

            if ($quantity < 1) {
                unset($items[$productId]);
                $this->persist($user, $items);

                return;
            }

            $product = $this->findOrderableProduct($productId);

            if (! $product instanceof Product || ! $product->store instanceof Store) {
                throw CartException::productNotOrderable();
            }

            if ($product->stock < 1) {
                throw CartException::soldOut();
            }

            if ($quantity > $product->stock) {
                throw CartException::insufficientStock($product->stock, $product->sales_unit);
            }

            try {
                $resolved = $this->priceResolver->resolve($product, $quantity);
            } catch (DomainException) {
                throw CartException::productNotOrderable();
            }

            $items[$productId]['quantity'] = $quantity;
            $items[$productId]['unit_price_at_add'] = $resolved->unitPrice;

            $this->persist($user, $items);
        });
    }

    /**
     * Menghapus satu produk dari keranjang user.
     */
    public function remove(User $user, int $productId): void
    {
        $this->withUserLock($user, function () use ($user, $productId): void {
            $items = $this->load($user);

            if (! isset($items[$productId])) {
                return;
            }

            unset($items[$productId]);
            $this->persist($user, $items);
        });
    }

    /**
     * Mengosongkan seluruh isi keranjang milik user (menghapus key Redis miliknya saja).
     */
    public function clear(User $user): void
    {
        $this->withUserLock($user, function () use ($user): void {
            Redis::del($this->keyForUser($user));
        });
    }

    /**
     * Menghitung total kuantitas item langsung dari Redis (ringan untuk badge header).
     */
    public function totalQuantity(User $user): int
    {
        $items = $this->load($user);
        $total = 0;

        foreach ($items as $item) {
            $total += $item['quantity'];
        }

        return $total;
    }

    /**
     * Menyusun tampilan keranjang TERREVALIDASI dari MariaDB (anti N+1).
     *
     * Baris yang tidak valid tetap ditampilkan dengan penjelasan isu agar pembeli
     * dapat menghapus atau menyesuaikan jumlahnya, namun tidak dihitung ke total tagihan
     * dan membuat `CartView::isOrderable()` bernilai `false`.
     */
    public function view(User $user): CartView
    {
        $items = $this->load($user);

        if ($items === []) {
            return new CartView(
                lines: [],
                storeGroups: [],
                subtotal: 0,
                shippingTotal: 0,
                totalQuantity: 0,
                hasBlockingIssues: false,
            );
        }

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('id', array_keys($items))
            ->with([
                'store:id,name,slug,status',
                'store.shippingRate' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')
                    ->orderBy('price_type')
                    ->orderBy('min_qty'),
            ])
            ->get()
            ->keyBy('id');

        $lines = [];
        $groupedLines = [];
        $groupMeta = [];
        $subtotal = 0;
        $totalQuantity = 0;
        $hasBlockingIssues = false;

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            $line = $this->revalidateLine($item, $product);

            $lines[] = $line;
            $totalQuantity += $line->quantity;

            if ($line->available) {
                $subtotal += $line->lineTotal;
            } else {
                $hasBlockingIssues = true;
            }

            $storeId = $line->storeId;
            $groupedLines[$storeId][] = $line;

            if (! isset($groupMeta[$storeId])) {
                $ratePerKg = $product?->store?->shippingRate?->rate_per_kg;
                $groupMeta[$storeId] = [
                    'store_name' => $line->storeName,
                    'store_slug' => $line->storeSlug,
                    'rate_per_kg' => $ratePerKg !== null ? (int) $ratePerKg : null,
                ];
            }
        }

        $storeGroups = [];
        $shippingTotal = 0;

        foreach ($groupedLines as $storeId => $storeLines) {
            $storeSubtotal = 0;
            $storeWeightGram = 0;
            $storeBlocking = false;

            foreach ($storeLines as $storeLine) {
                if ($storeLine->available) {
                    $storeSubtotal += $storeLine->lineTotal;
                    $storeWeightGram += $storeLine->totalWeightGram;
                } else {
                    $storeBlocking = true;
                }
            }

            $billableKg = $storeWeightGram > 0
                ? max(1, (int) ceil($storeWeightGram / 1000))
                : 0;

            $ratePerKg = $groupMeta[$storeId]['rate_per_kg'];
            $shippingFee = ($ratePerKg !== null && $billableKg > 0)
                ? $billableKg * $ratePerKg
                : 0;

            $shippingTotal += $shippingFee;

            $storeGroups[] = new CartStoreGroup(
                storeId: $storeId,
                storeName: $groupMeta[$storeId]['store_name'],
                storeSlug: $groupMeta[$storeId]['store_slug'],
                lines: $storeLines,
                subtotal: $storeSubtotal,
                totalWeightGram: $storeWeightGram,
                billableKg: $billableKg,
                ratePerKg: $ratePerKg,
                shippingFee: $shippingFee,
                hasBlockingIssues: $storeBlocking,
            );
        }

        return new CartView(
            lines: $lines,
            storeGroups: $storeGroups,
            subtotal: $subtotal,
            shippingTotal: $shippingTotal,
            totalQuantity: $totalQuantity,
            hasBlockingIssues: $hasBlockingIssues,
        );
    }

    /**
     * @param  CartRedisItem  $item
     */
    private function revalidateLine(array $item, ?Product $product): CartLine
    {
        $quantity = $item['quantity'];
        $issues = [];
        $available = true;

        $store = $product?->store;
        $storeActive = $store instanceof Store && $store->isActive();

        if (! $product instanceof Product || ! $storeActive || $product->status !== 'aktif') {
            $issues[] = 'product_unavailable';
            $available = false;
        }

        $unitPrice = 0;
        $priceType = 'normal';
        $appliedMinQty = null;

        if ($product instanceof Product) {
            try {
                $resolved = $this->priceResolver->resolve($product, max(1, $quantity));
                $unitPrice = $resolved->unitPrice;
                $priceType = $resolved->priceType;
                $appliedMinQty = $resolved->appliedMinQty;
            } catch (DomainException) {
                if (! in_array('product_unavailable', $issues, true)) {
                    $issues[] = 'product_unavailable';
                }
                $available = false;
            }
        }

        if ($available && $product instanceof Product && $product->stock < $quantity) {
            $issues[] = 'insufficient_stock';
            $available = false;
        }

        if ($available && $store instanceof Store && $store->shippingRate === null) {
            $issues[] = 'shipping_rate_missing';
            $available = false;
        }

        if ($product instanceof Product && $unitPrice > 0 && $item['unit_price_at_add'] > 0 && $unitPrice !== $item['unit_price_at_add']) {
            $issues[] = 'price_changed';
        }

        $weightGram = $product instanceof Product ? $product->weight_gram : 0;
        $lineTotal = $available ? $unitPrice * $quantity : 0;
        $totalWeightGram = $available ? $weightGram * $quantity : 0;

        return new CartLine(
            productId: $item['product_id'],
            storeId: $product instanceof Product ? $product->store_id : $item['store_id'],
            storeName: $store instanceof Store ? $store->name : $item['store_name_at_add'],
            storeSlug: $store instanceof Store ? $store->slug : $item['store_slug_at_add'],
            productName: $product instanceof Product ? $product->name : $item['product_name_at_add'],
            salesUnit: $product instanceof Product ? $product->sales_unit : $item['sales_unit_at_add'],
            photoUrl: $product instanceof Product ? $product->photoUrl() : null,
            weightGram: $weightGram,
            stock: $product instanceof Product ? $product->stock : 0,
            quantity: $quantity,
            unitPrice: $unitPrice,
            unitPriceAtAdd: $item['unit_price_at_add'],
            priceType: $priceType,
            appliedMinQty: $appliedMinQty,
            lineTotal: $lineTotal,
            totalWeightGram: $totalWeightGram,
            available: $available,
            issues: $issues,
        );
    }

    /**
     * Mengambil satu produk yang sah untuk ditambahkan ke keranjang (toko aktif & produk aktif).
     * Bypass global scope tenant terkontrol dengan filter pengganti eksplisit.
     */
    private function findOrderableProduct(int $productId): ?Product
    {
        return Product::query()
            ->withoutGlobalScope('tenant')
            ->whereKey($productId)
            ->where('status', 'aktif')
            ->whereHas('store', function (Builder $query): void {
                $query->where('status', 'aktif');
            })
            ->with([
                'store:id,name,slug,status',
                'store.shippingRate' => fn ($query) => $query->withoutGlobalScope('tenant'),
                'prices' => fn ($query) => $query->withoutGlobalScope('tenant')
                    ->orderBy('price_type')
                    ->orderBy('min_qty'),
            ])
            ->first();
    }

    /**
     * @param  callable(): void  $callback
     */
    private function withUserLock(User $user, callable $callback): void
    {
        $repository = Cache::store('redis');

        if (! $repository instanceof CacheRepository) {
            $callback();

            return;
        }

        $store = $repository->getStore();

        if (! $store instanceof LockProvider) {
            $callback();

            return;
        }

        $lockKey = 'lock:'.$this->keyForUser($user);

        try {
            $store->lock($lockKey, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, $callback);
        } catch (LockTimeoutException) {
            throw CartException::lockTimeout();
        }
    }

    /**
     * @return array<int, CartRedisItem>
     */
    private function load(User $user): array
    {
        $raw = Redis::get($this->keyForUser($user));

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! isset($decoded['items']) || ! is_array($decoded['items'])) {
            return [];
        }

        $items = [];

        foreach ($decoded['items'] as $entry) {
            if (! is_array($entry) || ! isset($entry['product_id'], $entry['quantity'])) {
                continue;
            }

            $productId = (int) $entry['product_id'];
            $quantity = (int) $entry['quantity'];

            if ($productId < 1 || $quantity < 1) {
                continue;
            }

            $items[$productId] = [
                'product_id' => $productId,
                'store_id' => (int) ($entry['store_id'] ?? 0),
                'quantity' => $quantity,
                'unit_price_at_add' => (int) ($entry['unit_price_at_add'] ?? 0),
                'product_name_at_add' => (string) ($entry['product_name_at_add'] ?? ''),
                'sales_unit_at_add' => (string) ($entry['sales_unit_at_add'] ?? 'pcs'),
                'store_name_at_add' => (string) ($entry['store_name_at_add'] ?? ''),
                'store_slug_at_add' => (string) ($entry['store_slug_at_add'] ?? ''),
            ];
        }

        return $items;
    }

    /**
     * @param  array<int, CartRedisItem>  $items
     */
    private function persist(User $user, array $items): void
    {
        $key = $this->keyForUser($user);

        if ($items === []) {
            Redis::del($key);

            return;
        }

        $payload = json_encode([
            'version' => 1,
            'items' => array_values($items),
        ], JSON_THROW_ON_ERROR);

        Redis::setex($key, self::TTL_SECONDS, $payload);
    }
}
