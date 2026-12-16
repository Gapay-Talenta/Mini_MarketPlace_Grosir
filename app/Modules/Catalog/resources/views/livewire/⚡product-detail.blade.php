<?php

use App\Models\Product;
use App\Models\User;
use App\Modules\Catalog\Data\ResolvedWholesalePrice;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use App\Modules\Catalog\Services\WholesalePriceResolver;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Detail produk publik dengan simulasi kalkulator tier harga grosir real-time.
 */
new class extends Component
{
    #[Locked]
    public int $productId = 0;

    public int $qty = 1;

    public ?string $cartNotice = null;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
    }

    public function addToCart(): mixed
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return $this->redirectRoute('login', navigate: true);
        }

        $this->resetErrorBag('cart');
        $this->cartNotice = null;

        $qty = max(1, $this->qty);
        $product = $this->product;

        try {
            app(CartService::class)->add($user, $product->id, $qty);
            $this->cartNotice = "Berhasil menambahkan {$qty} {$product->sales_unit} {$product->name} ke keranjang.";
            $this->dispatch('cart-updated');
        } catch (CartException $e) {
            $this->addError('cart', $e->getMessage());
        }

        return null;
    }

    public function incrementQty(): void
    {
        $max = max(1, $this->product->stock);
        if ($this->qty < $max) {
            $this->qty++;
        }
    }

    public function decrementQty(): void
    {
        if ($this->qty > 1) {
            $this->qty--;
        }
    }

    public function selectTierQty(int $minQty): void
    {
        $max = max(1, $this->product->stock);
        $this->qty = min(max(1, $minQty), $max);
    }

    public function updatedQty(): void
    {
        $max = max(1, min($this->product->stock, 1_000_000));
        $this->qty = min(max(1, $this->qty), $max);
    }

    #[Computed]
    public function product(): Product
    {
        $product = app(PublicCatalogQuery::class)->findPublicProduct($this->productId);
        abort_if($product === null, 404);

        return $product;
    }

    #[Computed]
    public function resolvedPrice(): ResolvedWholesalePrice
    {
        $safeQty = min(max(1, $this->qty), max(1, min($this->product->stock, 1_000_000)));

        return app(WholesalePriceResolver::class)->resolve($this->product, $safeQty);
    }
};
?>

@php
    $product = $this->product;
    $resolved = $this->resolvedPrice;
    $normal = $product->prices->firstWhere('price_type', 'normal');
    $tiers = $product->prices->where('price_type', 'grosir')->sortBy('min_qty');
    $sellable = $product->isSellable();
    $safeQty = min(max(1, $qty), max(1, min($product->stock, 1_000_000)));
    $totalWeightGram = $product->weight_gram * $safeQty;
    $billableKg = max(1, (int) ceil($totalWeightGram / 1000));
    $ratePerKg = $product->store->shippingRate?->rate_per_kg;
@endphp

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
    <!-- Kolom Kiri: Foto & Deskripsi -->
    <div class="space-y-4 lg:col-span-5">
        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="relative aspect-square bg-slate-100 dark:bg-slate-800">
                @if ($product->photoUrl())
                    <img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="h-full w-full object-cover" />
                @else
                    <div class="flex h-full w-full items-center justify-center text-5xl font-black text-slate-300 dark:text-slate-600">
                        {{ Str::upper(Str::substr($product->name, 0, 2)) }}
                    </div>
                @endif

                @unless ($sellable)
                    <span class="absolute right-3 top-3 rounded bg-rose-600 px-3 py-1 text-xs font-extrabold uppercase tracking-wider text-white">
                        STOK HABIS
                    </span>
                @endunless
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">Deskripsi Produk</h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                {{ $product->description ?: 'Belum ada deskripsi tambahan dari toko.' }}
            </p>
        </div>
    </div>

    <!-- Kolom Kanan: Info Harga, Tabel Tier & Kalkulator Qty -->
    <div class="space-y-5 lg:col-span-7">
        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :status="$sellable ? 'active' : 'suspended'">
                    {{ $sellable ? 'Tersedia' : 'Habis' }}
                </x-status-badge>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                    {{ $product->categoryLabel() }}
                </span>
                <a href="{{ route('customer.home', ['store' => $product->store->slug]) }}" class="ms-auto text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
                    {{ $product->store->name }} &rarr;
                </a>
            </div>

            <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                {{ $product->name }}
            </h1>

            <div class="mt-4 flex flex-wrap items-baseline gap-2">
                <span class="font-mono text-3xl font-black text-slate-950 dark:text-slate-100">
                    Rp {{ number_format($resolved->unitPrice, 0, ',', '.') }}
                </span>
                <span class="text-sm font-semibold text-slate-500">/ {{ $product->salesUnitLabel() }}</span>

                @if ($resolved->isWholesale())
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-extrabold text-amber-900 dark:bg-amber-950/70 dark:text-amber-300">
                        Tier Grosir &ge; {{ $resolved->appliedMinQty }} {{ $product->sales_unit }}
                    </span>
                @else
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        Harga Normal
                    </span>
                @endif
            </div>

            <!-- Metadata Fisik & Ongkir -->
            <div class="mt-4 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3.5 text-xs sm:grid-cols-3 dark:bg-slate-950/60">
                <div>
                    <div class="text-slate-500">Stok Tersedia</div>
                    <div class="mt-0.5 font-mono font-bold text-slate-900 dark:text-slate-100">
                        {{ number_format($product->stock, 0, ',', '.') }} {{ $product->sales_unit }}
                    </div>
                </div>
                <div>
                    <div class="text-slate-500">Berat / {{ $product->sales_unit }}</div>
                    <div class="mt-0.5 font-mono font-bold text-slate-900 dark:text-slate-100">
                        {{ number_format($product->weight_gram, 0, ',', '.') }} g
                    </div>
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <div class="text-slate-500">Tarif Ongkir Toko</div>
                    <div class="mt-0.5 font-mono font-bold text-slate-900 dark:text-slate-100">
                        {{ $ratePerKg !== null ? 'Rp '.number_format($ratePerKg, 0, ',', '.').' / kg' : 'Belum diatur' }}
                    </div>
                </div>
            </div>

            <!-- Tabel Tier Harga Grosir -->
            <div class="mt-5">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Daftar Harga Grosir Bertingkat
                </h2>
                <div class="mt-2 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-[11px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <tr>
                                <th class="px-3.5 py-2.5">Minimal Pembelian</th>
                                <th class="px-3.5 py-2.5">Harga per {{ $product->salesUnitLabel() }}</th>
                                <th class="px-3.5 py-2.5 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                            <tr @class(['bg-amber-50/70 dark:bg-amber-950/30' => ! $resolved->isWholesale()])>
                                <td class="px-3.5 py-2.5 font-semibold">1 {{ $product->sales_unit }} (Normal)</td>
                                <td class="px-3.5 py-2.5 font-mono font-bold">Rp {{ number_format((int) ($normal?->amount ?? 0), 0, ',', '.') }}</td>
                                <td class="px-3.5 py-2.5 text-right">
                                    @if (! $resolved->isWholesale())
                                        <span class="font-bold text-amber-700 dark:text-amber-400">Aktif</span>
                                    @endif
                                </td>
                            </tr>
                            @foreach ($tiers as $tier)
                                @php
                                    $isCurrentTier = $resolved->isWholesale() && $resolved->appliedMinQty === $tier->min_qty;
                                @endphp
                                <tr wire:key="tier-info-{{ $tier->id }}" @class(['bg-amber-50/70 dark:bg-amber-950/30' => $isCurrentTier])>
                                    <td class="px-3.5 py-2.5 font-semibold">
                                        &ge; {{ $tier->min_qty }} {{ $product->sales_unit }}
                                    </td>
                                    <td class="px-3.5 py-2.5 font-mono font-bold text-slate-900 dark:text-slate-100">
                                        Rp {{ number_format($tier->amount, 0, ',', '.') }}
                                    </td>
                                    <td class="px-3.5 py-2.5 text-right">
                                        @if ($isCurrentTier)
                                            <span class="font-bold text-amber-700 dark:text-amber-400">Aktif</span>
                                        @elseif ($sellable)
                                            <button type="button" wire:click="selectTierQty({{ $tier->min_qty }})" class="cursor-pointer font-semibold text-slate-600 underline hover:text-amber-700 dark:text-slate-300">
                                                Pilih {{ $tier->min_qty }}
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Simulasi Qty & Subtotal -->
            <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/60">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <label for="sim-qty" class="text-xs font-bold text-slate-700 dark:text-slate-200">
                            Jumlah Pembelian ({{ $product->salesUnitLabel() }})
                        </label>
                        <div class="mt-1.5 flex items-center gap-2">
                            <button type="button" wire:click="decrementQty" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-md border border-slate-300 bg-white font-bold hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900">&minus;</button>
                            <input
                                id="sim-qty"
                                type="number"
                                min="1"
                                max="{{ max(1, $product->stock) }}"
                                wire:model.live.debounce.200ms="qty"
                                class="h-10 w-24 rounded-md border border-slate-300 bg-white px-3 text-center font-mono text-sm font-bold dark:border-slate-700 dark:bg-slate-900"
                            />
                            <button type="button" wire:click="incrementQty" class="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-md border border-slate-300 bg-white font-bold hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900">+</button>
                        </div>
                    </div>

                    <div class="text-right">
                        <div class="text-xs text-slate-500">Estimasi Subtotal Produk</div>
                        <div class="font-mono text-xl font-black text-slate-950 dark:text-slate-100">
                            Rp {{ number_format($resolved->subtotal(), 0, ',', '.') }}
                        </div>
                        <div class="text-[11px] text-slate-500">
                            Estimasi berat: <span class="font-mono font-semibold">{{ $billableKg }} kg</span>
                            @if ($ratePerKg !== null)
                                &middot; Ongkir est. <span class="font-mono font-semibold">Rp {{ number_format($billableKg * $ratePerKg, 0, ',', '.') }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                @error('cart')
                    <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                        {{ $message }}
                    </div>
                @enderror

                @if ($cartNotice)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                        <span>{{ $cartNotice }}</span>
                        <a href="{{ route('cart.index') }}" class="font-extrabold underline hover:text-emerald-950 dark:hover:text-emerald-200" wire:navigate>
                            Lihat Keranjang &rarr;
                        </a>
                    </div>
                @endif

                <div class="mt-4">
                    @if (! $sellable)
                        <x-button variant="secondary" class="w-full" disabled>Stok Produk Habis</x-button>
                    @elseif (! auth()->check())
                        <a href="{{ route('login') }}" class="block" wire:navigate>
                            <x-button variant="primary" class="w-full">Masuk untuk Mulai Belanja</x-button>
                        </a>
                    @else
                        <x-button type="button" variant="primary" class="w-full" wire:click="addToCart" wire:loading.attr="disabled">
                            Tambah ke Keranjang
                        </x-button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>