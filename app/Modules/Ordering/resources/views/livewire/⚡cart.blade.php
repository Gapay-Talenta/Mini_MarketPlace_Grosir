<?php

use App\Models\User;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Komponen keranjang belanja multi-toko milik user login.
 * Seluruh harga, tier grosir, stok, dan estimasi ongkir direvalidasi ulang dari MariaDB.
 */
new class extends Component
{
    public ?string $statusMessage = null;

    #[Computed]
    public function cart(): CartView
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User) {
            return new CartView([], [], 0, 0, 0, false);
        }

        return app(CartService::class)->view($user);
    }

    #[On('cart-updated')]
    public function revalidate(): void
    {
        unset($this->cart);
    }

    public function increment(int $productId): void
    {
        $currentQty = $this->findLineQty($productId);
        if ($currentQty === null) {
            return;
        }

        $this->updateQty($productId, $currentQty + 1);
    }

    public function decrement(int $productId): void
    {
        $currentQty = $this->findLineQty($productId);
        if ($currentQty === null) {
            return;
        }

        $this->updateQty($productId, $currentQty - 1);
    }

    public function updateQty(int $productId, int $quantity): void
    {
        $user = $this->authenticatedUser();
        if (! $user instanceof User) {
            return;
        }

        $this->resetErrorBag('cart');
        $this->statusMessage = null;

        try {
            app(CartService::class)->setQuantity($user, $productId, $quantity);
            unset($this->cart);
            $this->dispatch('cart-updated');
        } catch (CartException $e) {
            $this->addError('cart', $e->getMessage());
            unset($this->cart);
        }
    }

    public function remove(int $productId): void
    {
        $user = $this->authenticatedUser();
        if (! $user instanceof User) {
            return;
        }

        $this->resetErrorBag('cart');
        app(CartService::class)->remove($user, $productId);
        $this->statusMessage = 'Produk dihapus dari keranjang.';
        unset($this->cart);
        $this->dispatch('cart-updated');
    }

    public function clearCart(): void
    {
        $user = $this->authenticatedUser();
        if (! $user instanceof User) {
            return;
        }

        $this->resetErrorBag('cart');
        app(CartService::class)->clear($user);
        $this->statusMessage = 'Keranjang berhasil dikosongkan.';
        unset($this->cart);
        $this->dispatch('cart-updated');
    }

    private function authenticatedUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function findLineQty(int $productId): ?int
    {
        foreach ($this->cart->lines as $line) {
            if ($line->productId === $productId) {
                return $line->quantity;
            }
        }

        return null;
    }
};
?>

@php
    $cart = $this->cart;
@endphp

<div class="space-y-4" aria-label="Keranjang belanja">
    @error('cart')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
            {{ $message }}
        </div>
    @enderror

    @if ($statusMessage)
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ $statusMessage }}
        </div>
    @endif

    @if ($cart->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Keranjang Belanja Kosong"
                description="Belum ada produk grosir di keranjang Anda. Jelajahi katalog untuk membandingkan harga normal dan tier kuantitas lintas toko."
            >
                <a href="{{ route('catalog.index') }}" wire:navigate>
                    <x-button variant="primary">Jelajahi Katalog Grosir</x-button>
                </a>
            </x-empty-state>
        </div>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- Daftar Item Dikelompokkan per Toko -->
            <div class="space-y-5 lg:col-span-8">
                @foreach ($cart->storeGroups as $group)
                    <section
                        wire:key="cart-store-{{ $group->storeId }}"
                        class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-950/60">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                                <a
                                    href="{{ route('customer.home', ['store' => $group->storeSlug]) }}"
                                    class="text-sm font-extrabold text-slate-900 hover:text-amber-700 hover:underline dark:text-slate-100 dark:hover:text-amber-400"
                                    wire:navigate
                                >
                                    {{ $group->storeName }}
                                </a>
                            </div>
                            <div class="text-xs text-slate-500 dark:text-slate-400">
                                @if ($group->hasShippingRate())
                                    Ongkir: <span class="font-mono font-bold text-slate-700 dark:text-slate-200">Rp {{ number_format((int) $group->ratePerKg, 0, ',', '.') }}/kg</span>
                                @else
                                    <span class="font-semibold text-rose-600">Tarif ongkir belum diatur</span>
                                @endif
                            </div>
                        </div>

                        <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($group->lines as $line)
                                <li
                                    wire:key="cart-line-{{ $line->productId }}"
                                    @class([
                                        'p-5 transition',
                                        'bg-rose-50/40 dark:bg-rose-950/10' => ! $line->available,
                                    ])
                                >
                                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                        <!-- Thumbnail -->
                                        <a
                                            href="{{ route('catalog.show', ['product' => $line->productId]) }}"
                                            class="relative h-20 w-20 shrink-0 overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800"
                                            wire:navigate
                                        >
                                            @if ($line->photoUrl)
                                                <img src="{{ $line->photoUrl }}" alt="{{ $line->productName }}" class="h-full w-full object-cover" />
                                            @else
                                                <div class="flex h-full w-full items-center justify-center text-sm font-black text-slate-400">
                                                    {{ Str::upper(Str::substr($line->productName, 0, 2)) }}
                                                </div>
                                            @endif
                                        </a>

                                        <!-- Detail Produk & Harga -->
                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div class="flex flex-wrap items-start justify-between gap-2">
                                                <a
                                                    href="{{ route('catalog.show', ['product' => $line->productId]) }}"
                                                    class="text-sm font-bold text-slate-900 hover:text-amber-700 hover:underline dark:text-slate-100"
                                                    wire:navigate
                                                >
                                                    {{ $line->productName }}
                                                </a>

                                                <div class="text-right font-mono text-sm font-black text-slate-950 dark:text-slate-100">
                                                    @if ($line->available)
                                                        Rp {{ number_format($line->lineTotal, 0, ',', '.') }}
                                                    @else
                                                        <span class="text-xs font-bold text-rose-600">Tidak dihitung</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
                                                <span class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                                    Rp {{ number_format($line->unitPrice, 0, ',', '.') }} / {{ $line->salesUnit }}
                                                </span>

                                                @if ($line->isWholesale())
                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-extrabold text-amber-900 dark:bg-amber-950/70 dark:text-amber-300">
                                                        Tier Grosir &ge; {{ $line->appliedMinQty }} {{ $line->salesUnit }}
                                                    </span>
                                                @else
                                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                        Harga Normal
                                                    </span>
                                                @endif

                                                @if ($line->weightGram > 0)
                                                    <span class="text-[11px] text-slate-500">
                                                        &middot; {{ number_format($line->weightGram, 0, ',', '.') }} g/{{ $line->salesUnit }}
                                                    </span>
                                                @endif
                                            </div>

                                            <!-- Banner Revalidasi -->
                                            @if ($line->hasIssue('product_unavailable'))
                                                <p class="rounded-md bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                                                    Produk tidak lagi tersedia atau toko sedang nonaktif. Hapus item ini untuk melanjutkan.
                                                </p>
                                            @endif

                                            @if ($line->hasIssue('insufficient_stock'))
                                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                                                    <span>Stok tidak mencukupi (tersedia {{ $line->stock }} {{ $line->salesUnit }}).</span>
                                                    @if ($line->stock > 0)
                                                        <button
                                                            type="button"
                                                            wire:click="updateQty({{ $line->productId }}, {{ $line->stock }})"
                                                            class="cursor-pointer rounded bg-rose-700 px-2 py-0.5 text-[11px] font-bold text-white hover:bg-rose-800"
                                                        >
                                                            Sesuaikan ke {{ $line->stock }}
                                                        </button>
                                                    @endif
                                                </div>
                                            @endif

                                            @if ($line->hasIssue('shipping_rate_missing'))
                                                <p class="rounded-md bg-rose-100 px-2.5 py-1.5 text-xs font-semibold text-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                                                    Toko belum mengatur tarif ongkir per kg sehingga belum dapat dipesan.
                                                </p>
                                            @endif

                                            @if ($line->priceChanged() && $line->available)
                                                <p class="rounded-md bg-amber-100 px-2.5 py-1.5 text-xs font-semibold text-amber-900 dark:bg-amber-950/60 dark:text-amber-300">
                                                    Harga diperbarui dari Rp {{ number_format($line->unitPriceAtAdd, 0, ',', '.') }} menjadi Rp {{ number_format($line->unitPrice, 0, ',', '.') }} / {{ $line->salesUnit }}.
                                                </p>
                                            @endif

                                            <!-- Kontrol Kuantitas & Hapus -->
                                            <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                                                <div class="flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        wire:click="decrement({{ $line->productId }})"
                                                        class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border border-slate-300 bg-white text-sm font-bold hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800"
                                                        aria-label="Kurangi jumlah {{ $line->productName }}"
                                                    >&minus;</button>
                                                    <span class="min-w-10 text-center font-mono text-xs font-bold text-slate-900 dark:text-slate-100">
                                                        {{ $line->quantity }}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        wire:click="increment({{ $line->productId }})"
                                                        @disabled(! $line->available || $line->quantity >= $line->stock)
                                                        class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border border-slate-300 bg-white text-sm font-bold hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:bg-slate-800"
                                                        aria-label="Tambah jumlah {{ $line->productName }}"
                                                    >+</button>
                                                    <span class="ms-1 text-[11px] text-slate-500">
                                                        {{ $line->salesUnit }} (stok: {{ $line->stock }})
                                                    </span>
                                                </div>

                                                <button
                                                    type="button"
                                                    wire:click="remove({{ $line->productId }})"
                                                    class="cursor-pointer text-xs font-semibold text-rose-600 hover:underline dark:text-rose-400"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        <!-- Ringkasan per Toko (Calon Sub-Order) -->
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-5 py-3 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                            <div class="text-slate-600 dark:text-slate-400">
                                Estimasi berat: <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ number_format($group->totalWeightGram, 0, ',', '.') }} g ({{ $group->billableKg }} kg)</span>
                                &middot; Ongkir est.: <span class="font-mono font-bold text-slate-800 dark:text-slate-200">Rp {{ number_format($group->shippingFee, 0, ',', '.') }}</span>
                            </div>
                            <div class="font-semibold text-slate-700 dark:text-slate-200">
                                Total Toko: <span class="font-mono text-sm font-black text-slate-950 dark:text-slate-100">Rp {{ number_format($group->total(), 0, ',', '.') }}</span>
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>

            <!-- Panel Ringkasan Keseluruhan -->
            <aside class="lg:col-span-4">
                <div class="sticky top-20 space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                            Ringkasan Belanja
                        </h2>
                        <button
                            type="button"
                            wire:click="revalidate"
                            class="cursor-pointer text-[11px] font-bold text-amber-700 hover:underline dark:text-amber-400"
                        >
                            Cek Ulang
                        </button>
                    </div>

                    <dl class="space-y-2.5 border-y border-slate-200 py-4 text-xs dark:border-slate-800">
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Jumlah Toko / Produk</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                {{ $cart->storeCount() }} toko &middot; {{ $cart->lineCount() }} produk ({{ $cart->totalQuantity }} unit)
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Subtotal Produk</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format($cart->subtotal, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Estimasi Total Ongkir</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format($cart->shippingTotal, 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    <div class="flex items-baseline justify-between">
                        <span class="text-sm font-bold text-slate-800 dark:text-slate-200">Estimasi Grand Total</span>
                        <span class="font-mono text-xl font-black text-slate-950 dark:text-slate-100">
                            Rp {{ number_format($cart->grandTotal(), 0, ',', '.') }}
                        </span>
                    </div>

                    @if ($cart->hasBlockingIssues)
                        <p class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                            Perbaiki atau hapus item bermasalah terlebih dahulu sebelum melanjutkan ke checkout.
                        </p>
                    @endif

                    <div class="space-y-2 pt-1">
                        @if ($cart->isOrderable())
                            <a
                                href="{{ route('checkout.index') }}"
                                wire:navigate
                                data-test="proceed-to-checkout-link"
                                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-md bg-amber-500 px-4 py-2 text-sm font-bold text-slate-950 shadow-xs transition-all hover:bg-amber-600 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2"
                            >
                                Lanjut ke Checkout &rarr;
                            </a>
                        @else
                            <x-button
                                variant="primary"
                                class="w-full"
                                disabled
                            >
                                Lanjut ke Checkout
                            </x-button>
                        @endif

                        <button
                            type="button"
                            wire:click="clearCart"
                            wire:confirm="Kosongkan seluruh isi keranjang belanja?"
                            class="w-full cursor-pointer rounded-md border border-slate-300 px-3 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                        >
                            Kosongkan Keranjang
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    @endif
</div>
