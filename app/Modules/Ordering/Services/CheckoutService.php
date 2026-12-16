<?php

namespace App\Modules\Ordering\Services;

use App\Models\CommissionRate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ShippingAddress;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreShippingRate;
use App\Models\SubOrder;
use App\Models\User;
use App\Modules\Catalog\Data\ResolvedWholesalePrice;
use App\Modules\Catalog\Services\WholesalePriceResolver;
use App\Modules\Ordering\Data\CheckoutResult;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Exceptions\CheckoutException;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Mengubah keranjang multi-toko di Redis menjadi order terpersist secara ATOMIK.
 *
 * Prinsip arsitektur & integritas:
 * - Idempoten via `orders.checkout_idempotency_key` (UNIQUE) + validasi kepemilikan `user_id`.
 * - Deterministic row locking (`orderBy('id')->lockForUpdate()`) pada tabel `products` untuk
 *   mencegah oversell dan meminimalkan deadlock pada checkout paralel.
 * - Revalidasi penuh di dalam lock: status toko/produk, stok, tier harga grosir, tarif ongkir/kg,
 *   dan tarif komisi effective-dated (`CommissionRate::effectiveAt`).
 * - Seluruh harga, tier, satuan, berat, ongkir, dan komisi disimpan sebagai snapshot historis.
 * - Tidak ada panggilan HTTP eksternal (payment gateway) di dalam transaksi DB.
 * - Keranjang Redis dibersihkan HANYA setelah transaksi DB berhasil commit.
 */
final class CheckoutService
{
    private const MAX_IDEMPOTENCY_KEY_LENGTH = 80;

    private const TRANSACTION_ATTEMPTS = 5;

    public const MAX_PENDING_ORDERS_PER_USER = 5;

    public function __construct(
        private readonly CartService $cart,
        private readonly WholesalePriceResolver $priceResolver,
    ) {}

    /**
     * Memproses checkout keranjang milik pembeli secara atomik dan idempoten.
     *
     * @throws CheckoutException
     */
    public function checkout(
        User $user,
        ShippingAddressData $address,
        string $idempotencyKey,
    ): CheckoutResult {
        $key = trim($idempotencyKey);

        if ($key === '' || strlen($key) > self::MAX_IDEMPOTENCY_KEY_LENGTH) {
            throw CheckoutException::invalidIdempotencyKey();
        }

        $lock = Cache::lock('checkout:user:'.$user->id, 10);

        try {
            /** @var CheckoutResult $result */
            $result = $lock->block(5, function () use ($user, $address, $key): CheckoutResult {
                $existing = $this->findExistingOrder($key);

                if ($existing instanceof Order) {
                    return $this->resolveExistingOrderResult($existing, $user);
                }

                $pendingCount = Order::query()
                    ->where('user_id', $user->id)
                    ->where('status', 'pending_payment')
                    ->count();

                if ($pendingCount >= self::MAX_PENDING_ORDERS_PER_USER) {
                    throw CheckoutException::tooManyPendingOrders(self::MAX_PENDING_ORDERS_PER_USER);
                }

                $cartView = $this->cart->view($user);

                if ($cartView->isEmpty()) {
                    throw CheckoutException::emptyCart();
                }

                if ($cartView->hasBlockingIssues) {
                    throw CheckoutException::cartNotOrderable();
                }

                /** @var array<int, int> $requestedQuantities */
                $requestedQuantities = [];
                /** @var array<int, string> $fallbackNames */
                $fallbackNames = [];

                foreach ($cartView->lines as $line) {
                    $requestedQuantities[$line->productId] = $line->quantity;
                    $fallbackNames[$line->productId] = $line->productName;
                }

                try {
                    $txResult = DB::transaction(
                        fn (): CheckoutResult => $this->executeAtomicCheckout(
                            user: $user,
                            address: $address,
                            idempotencyKey: $key,
                            requestedQuantities: $requestedQuantities,
                            fallbackNames: $fallbackNames,
                        ),
                        attempts: self::TRANSACTION_ATTEMPTS,
                    );
                } catch (UniqueConstraintViolationException $e) {
                    // Read-after-conflict bila dua request paralel mengirim idempotency key yang sama.
                    $existingAfterConflict = $this->findExistingOrder($key);

                    if ($existingAfterConflict instanceof Order) {
                        return $this->resolveExistingOrderResult($existingAfterConflict, $user);
                    }

                    throw $e;
                }

                if (! $txResult->isReplay) {
                    $this->cart->clear($user);
                }

                return $txResult;
            });

            return $result;
        } catch (LockTimeoutException) {
            throw CheckoutException::checkoutInProgress();
        }
    }

    /**
     * Eksekusi inti di dalam satu transaksi database.
     *
     * @param  array<int, int>  $requestedQuantities
     * @param  array<int, string>  $fallbackNames
     */
    private function executeAtomicCheckout(
        User $user,
        ShippingAddressData $address,
        string $idempotencyKey,
        array $requestedQuantities,
        array $fallbackNames,
    ): CheckoutResult {
        // Double-check idempotency di dalam batas transaksi.
        $existing = $this->findExistingOrder($idempotencyKey);

        if ($existing instanceof Order) {
            return $this->resolveExistingOrderResult($existing, $user);
        }

        $productIds = array_keys($requestedQuantities);
        sort($productIds, SORT_NUMERIC);

        /** @var Collection<int, Product> $lockedProducts */
        $lockedProducts = Product::query()
            ->withoutGlobalScope('tenant')
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $lockedProducts->load([
            'store:id,name,slug,status',
            'store.shippingRate' => fn ($query) => $query->withoutGlobalScope('tenant'),
            'prices' => fn ($query) => $query->withoutGlobalScope('tenant')
                ->orderBy('price_type')
                ->orderBy('min_qty'),
        ]);

        /**
         * @var array<int, array{
         *     store: Store,
         *     rate_per_kg: int,
         *     items: list<array{
         *         product: Product,
         *         qty: int,
         *         resolved: ResolvedWholesalePrice,
         *         line_total: int,
         *         total_weight_gram: int
         *     }>
         * }> $groupedByStore
         */
        $groupedByStore = [];

        foreach ($productIds as $productId) {
            $qty = $requestedQuantities[$productId];
            $fallbackName = $fallbackNames[$productId] ?? "Produk #{$productId}";
            $product = $lockedProducts->get($productId);

            if (! $product instanceof Product) {
                throw CheckoutException::productUnavailable($fallbackName);
            }

            $store = $product->store;

            if (! $store instanceof Store || ! $store->isActive() || $product->status !== 'aktif') {
                throw CheckoutException::productUnavailable($product->name);
            }

            if ($product->stock < $qty) {
                throw CheckoutException::insufficientStock($product->name, $product->stock, $product->sales_unit);
            }

            try {
                $resolved = $this->priceResolver->resolve($product, $qty);
            } catch (DomainException) {
                throw CheckoutException::productUnavailable($product->name);
            }

            $shippingRate = $store->shippingRate;

            if (! $shippingRate instanceof StoreShippingRate) {
                throw CheckoutException::shippingRateNotConfigured($store->name);
            }

            $storeId = $store->id;

            if (! isset($groupedByStore[$storeId])) {
                $groupedByStore[$storeId] = [
                    'store' => $store,
                    'rate_per_kg' => (int) $shippingRate->rate_per_kg,
                    'items' => [],
                ];
            }

            $groupedByStore[$storeId]['items'][] = [
                'product' => $product,
                'qty' => $qty,
                'resolved' => $resolved,
                'line_total' => $resolved->unitPrice * $qty,
                'total_weight_gram' => $product->weight_gram * $qty,
            ];
        }

        ksort($groupedByStore, SORT_NUMERIC);

        $now = now();
        $orderSubtotal = 0;
        $orderShippingTotal = 0;

        /**
         * @var list<array{
         *     store_id: int,
         *     subtotal: int,
         *     shipping_fee: int,
         *     total_weight_gram: int,
         *     rate_per_kg: int,
         *     commission_rate_percent: string,
         *     commission_amount: int,
         *     total: int,
         *     items: list<array{
         *         product: Product,
         *         qty: int,
         *         resolved: ResolvedWholesalePrice,
         *         line_total: int,
         *         total_weight_gram: int
         *     }>
         * }> $preparedSubOrders
         */
        $preparedSubOrders = [];

        foreach ($groupedByStore as $storeId => $group) {
            $commissionRate = CommissionRate::query()
                ->withoutGlobalScope('tenant')
                ->where('store_id', $storeId)
                ->effectiveAt($now)
                ->orderByDesc('valid_from')
                ->first();

            if (! $commissionRate instanceof CommissionRate) {
                throw CheckoutException::commissionNotConfigured($group['store']->name);
            }

            $storeSubtotal = 0;
            $storeWeightGram = 0;

            foreach ($group['items'] as $entry) {
                $storeSubtotal += $entry['line_total'];
                $storeWeightGram += $entry['total_weight_gram'];
            }

            $billableKg = $storeWeightGram > 0
                ? max(1, (int) ceil($storeWeightGram / 1000))
                : 0;
            $shippingFee = $billableKg * $group['rate_per_kg'];

            // Komisi platform dihitung hanya dari subtotal produk (ongkir masuk penuh ke toko).
            $commissionRatePercent = (string) $commissionRate->rate_percent;
            $commissionAmount = (int) round($storeSubtotal * ((float) $commissionRatePercent / 100));

            $orderSubtotal += $storeSubtotal;
            $orderShippingTotal += $shippingFee;

            $preparedSubOrders[] = [
                'store_id' => $storeId,
                'subtotal' => $storeSubtotal,
                'shipping_fee' => $shippingFee,
                'total_weight_gram' => $storeWeightGram,
                'rate_per_kg' => $group['rate_per_kg'],
                'commission_rate_percent' => $commissionRatePercent,
                'commission_amount' => $commissionAmount,
                'total' => $storeSubtotal + $shippingFee,
                'items' => $group['items'],
            ];
        }

        $order = Order::query()->create([
            'user_id' => (int) $user->getKey(),
            'status' => 'pending_payment',
            'subtotal' => $orderSubtotal,
            'shipping_total' => $orderShippingTotal,
            'grand_total' => $orderSubtotal + $orderShippingTotal,
            'checkout_idempotency_key' => $idempotencyKey,
        ]);

        ShippingAddress::query()->create(array_merge(
            $address->toDatabaseAttributes(),
            [
                'order_id' => $order->id,
                'created_at' => $now,
            ],
        ));

        foreach ($preparedSubOrders as $prepared) {
            /** @var SubOrder $subOrder */
            $subOrder = SubOrder::query()->withoutGlobalScope('tenant')->create([
                'order_id' => $order->id,
                'store_id' => $prepared['store_id'],
                'status' => 'pending_payment',
                'subtotal' => $prepared['subtotal'],
                'shipping_fee' => $prepared['shipping_fee'],
                'total_weight_gram' => $prepared['total_weight_gram'],
                'rate_per_kg' => $prepared['rate_per_kg'],
                'commission_rate_percent' => $prepared['commission_rate_percent'],
                'commission_amount' => $prepared['commission_amount'],
                'total' => $prepared['total'],
            ]);

            foreach ($prepared['items'] as $entry) {
                $product = $entry['product'];
                $qty = $entry['qty'];
                $resolved = $entry['resolved'];

                // Guarded decrement sebagai pertahanan lapis kedua di atas lockForUpdate().
                $affected = Product::query()
                    ->withoutGlobalScope('tenant')
                    ->where('id', $product->id)
                    ->where('store_id', $prepared['store_id'])
                    ->where('stock', '>=', $qty)
                    ->decrement('stock', $qty);

                if ($affected === 0) {
                    throw CheckoutException::insufficientStock($product->name, $product->stock, $product->sales_unit);
                }

                StockMovement::query()->withoutGlobalScope('tenant')->create([
                    'store_id' => $prepared['store_id'],
                    'product_id' => $product->id,
                    'qty_delta' => -$qty,
                    'movement_type' => 'checkout',
                    'reference_type' => SubOrder::class,
                    'reference_id' => $subOrder->id,
                    'created_at' => $now,
                ]);

                OrderItem::query()->withoutGlobalScope('tenant')->create([
                    'store_id' => $prepared['store_id'],
                    'sub_order_id' => $subOrder->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'price_amount' => $resolved->unitPrice,
                    'price_type' => $resolved->priceType,
                    'min_qty' => $resolved->appliedMinQty,
                    'qty' => $qty,
                    'sales_unit' => $product->sales_unit,
                    'weight_gram' => $product->weight_gram,
                    'line_total' => $entry['line_total'],
                    'created_at' => $now,
                ]);
            }
        }

        return new CheckoutResult($order, isReplay: false);
    }

    private function findExistingOrder(string $idempotencyKey): ?Order
    {
        return Order::query()
            ->where('checkout_idempotency_key', $idempotencyKey)
            ->first();
    }

    private function resolveExistingOrderResult(Order $existing, User $user): CheckoutResult
    {
        if ((int) $existing->user_id !== (int) $user->getKey()) {
            throw CheckoutException::idempotencyConflict();
        }

        return new CheckoutResult($existing, isReplay: true);
    }
}
