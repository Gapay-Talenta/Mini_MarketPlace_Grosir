<?php

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Services\CartService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Komponen katalog publik lintas toko (/katalog) atau terkunci 1 toko (/toko/{store}).
 * Search, category, dan storeId terikat ke query string URL agar mudah dibagikan.
 */
new class extends Component
{
    use WithPagination;

    #[Locked]
    public ?string $lockedStoreSlug = null;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: null)]
    public ?int $storeId = null;

    public ?string $cartNotice = null;

    public function mount(?string $lockedStoreSlug = null): void
    {
        $this->lockedStoreSlug = $lockedStoreSlug;
    }

    public function addToCart(int $productId): mixed
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return $this->redirectRoute('login', navigate: true);
        }

        $this->resetErrorBag('cart');
        $this->cartNotice = null;

        try {
            app(CartService::class)->add($user, $productId, 1);
            $this->cartNotice = 'Produk berhasil ditambahkan ke keranjang.';
            $this->dispatch('cart-updated');
        } catch (CartException $e) {
            $this->addError('cart', $e->getMessage());
        }

        return null;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingCategory(): void
    {
        $this->resetPage();
    }

    public function updatingStoreId(): void
    {
        $this->resetPage();
    }

    public function selectCategory(string $code): void
    {
        $this->category = $this->category === $code ? '' : $code;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->category = '';
        if ($this->lockedStoreSlug === null) {
            $this->storeId = null;
        }
        $this->resetPage();
    }

    #[Computed]
    public function lockedStore(): ?Store
    {
        if ($this->lockedStoreSlug === null) {
            return null;
        }

        return Store::query()
            ->where('slug', $this->lockedStoreSlug)
            ->where('status', 'aktif')
            ->first();
    }

    /**
     * @return Collection<int, Store>
     */
    #[Computed]
    public function stores(): Collection
    {
        return app(PublicCatalogQuery::class)->activeStores();
    }

    /**
     * @return LengthAwarePaginator<int, Product>|null
     */
    #[Computed]
    public function products(): ?LengthAwarePaginator
    {
        $effectiveStoreId = $this->storeId;

        if ($this->lockedStoreSlug !== null) {
            $store = $this->lockedStore;
            if (! $store instanceof Store) {
                return null;
            }
            $effectiveStoreId = $store->id;
        }

        return app(PublicCatalogQuery::class)->browse(
            search: trim($this->search),
            category: $this->category !== '' ? $this->category : null,
            storeId: $effectiveStoreId,
        );
    }
};
?>

<div class="space-y-5">
    @if ($lockedStoreSlug !== null && ! $this->lockedStore)
        <x-empty-state
            title="Toko Tidak Ditemukan atau Nonaktif"
            description="Toko grosir yang Anda cari sedang tidak aktif atau tidak tersedia."
        />
    @else
        @if ($this->lockedStore)
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <x-status-badge status="active">Mitra Grosir Aktif</x-status-badge>
                    <a href="{{ route('catalog.index') }}" class="text-xs font-semibold text-amber-700 underline hover:text-amber-800 dark:text-amber-400" wire:navigate>
                        &larr; Jelajahi Semua Toko
                    </a>
                </div>
                <h1 class="mt-2.5 text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                    {{ $this->lockedStore->name }}
                </h1>
                @if ($this->lockedStore->description)
                    <p class="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                        {{ $this->lockedStore->description }}
                    </p>
                @endif
            </div>
        @endif

        <!-- Bar Pencarian & Filter -->
        <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                <div class="{{ $lockedStoreSlug === null ? 'sm:col-span-7' : 'sm:col-span-10' }}">
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Cari produk grosir, merek, atau nama toko..."
                        class="min-h-11 w-full rounded-md border border-slate-300 bg-white px-3.5 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>

                @if ($lockedStoreSlug === null)
                    <div class="sm:col-span-3">
                        <select
                            wire:model.live="storeId"
                            class="min-h-11 w-full rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        >
                            <option value="">Semua Toko</option>
                            @foreach ($this->stores as $store)
                                <option value="{{ $store->id }}" wire:key="store-opt-{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="sm:col-span-2">
                    <x-button variant="secondary" class="w-full" wire:click="resetFilters">Reset</x-button>
                </div>
            </div>

            <!-- Chip Kategori -->
            <div class="flex flex-wrap gap-1.5">
                <button
                    type="button"
                    wire:click="selectCategory('')"
                    @class([
                        'cursor-pointer rounded-full px-3 py-1.5 text-xs font-bold transition-colors',
                        'bg-slate-950 text-amber-400 dark:bg-amber-500 dark:text-slate-950' => $category === '',
                        'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300' => $category !== '',
                    ])
                >
                    Semua Kategori
                </button>
                @foreach (\App\Models\Product::CATEGORIES as $code => $label)
                    <button
                        type="button"
                        wire:key="chip-{{ $code }}"
                        wire:click="selectCategory('{{ $code }}')"
                        @class([
                            'cursor-pointer rounded-full px-3 py-1.5 text-xs font-bold transition-colors',
                            'bg-slate-950 text-amber-400 dark:bg-amber-500 dark:text-slate-950' => $category === $code,
                            'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300' => $category !== $code,
                        ])
                    >
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div wire:loading class="text-xs font-medium text-amber-700 dark:text-amber-400">
            Memuat katalog produk...
        </div>

        @error('cart')
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                {{ $message }}
            </div>
        @enderror

        @if ($cartNotice)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
                <span>{{ $cartNotice }}</span>
                <a href="{{ route('cart.index') }}" class="font-extrabold underline hover:text-emerald-950 dark:hover:text-emerald-200" wire:navigate>
                    Lihat Keranjang &rarr;
                </a>
            </div>
        @endif

        <!-- Grid Produk -->
        @if ($this->products && $this->products->isNotEmpty())
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($this->products as $product)
                    @php
                        $normal = $product->prices->firstWhere('price_type', 'normal');
                        $tiers = $product->prices->where('price_type', 'grosir')->sortBy('min_qty');
                        $lowestTier = $tiers->sortBy('amount')->first();
                        $sellable = $product->isSellable();
                        $detailUrl = Route::has('catalog.show') ? route('catalog.show', ['product' => $product->id]) : '#';
                    @endphp
                    <article
                        wire:key="pub-prod-{{ $product->id }}"
                        @class([
                            'flex flex-col overflow-hidden rounded-xl border bg-white shadow-2xs transition hover:border-amber-400 dark:bg-slate-900',
                            'border-slate-200 dark:border-slate-800' => $sellable,
                            'border-slate-200/70 opacity-75 dark:border-slate-800/70' => ! $sellable,
                        ])
                    >
                        <a href="{{ $detailUrl }}" class="relative block aspect-[4/3] bg-slate-100 dark:bg-slate-800" @if ($detailUrl !== '#') wire:navigate @endif>
                            @if ($product->photoUrl())
                                <img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="h-full w-full object-cover" loading="lazy" />
                            @else
                                <div class="flex h-full w-full items-center justify-center text-2xl font-black tracking-tight text-slate-300 dark:text-slate-600">
                                    {{ Str::upper(Str::substr($product->name, 0, 2)) }}
                                </div>
                            @endif

                            <span class="absolute left-2.5 top-2.5 rounded bg-slate-950/80 px-2 py-0.5 text-[10px] font-bold text-white backdrop-blur-xs">
                                {{ $product->categoryLabel() }}
                            </span>

                            @unless ($sellable)
                                <span class="absolute right-2.5 top-2.5 rounded bg-rose-600 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-white">
                                    HABIS
                                </span>
                            @endunless
                        </a>

                        <div class="flex flex-1 flex-col p-4">
                            <a href="{{ route('customer.home', ['store' => $product->store->slug]) }}" class="truncate text-[11px] font-semibold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
                                {{ $product->store->name }}
                            </a>

                            <h3 class="mt-1 line-clamp-2 text-sm font-extrabold text-slate-950 dark:text-slate-100">
                                <a href="{{ $detailUrl }}" class="hover:text-amber-600 dark:hover:text-amber-400" @if ($detailUrl !== '#') wire:navigate @endif>
                                    {{ $product->name }}
                                </a>
                            </h3>

                            <div class="mt-2 font-mono text-base font-extrabold text-slate-950 dark:text-slate-100">
                                Rp {{ number_format((int) ($normal?->amount ?? 0), 0, ',', '.') }}
                                <span class="font-sans text-[11px] font-medium text-slate-500">/ {{ $product->salesUnitLabel() }}</span>
                            </div>

                            @if ($tiers->isNotEmpty())
                                <div class="mt-2 space-y-1 rounded-lg bg-amber-50/80 p-2 dark:bg-amber-950/30">
                                    <div class="text-[10px] font-extrabold uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                        Harga Grosir {{ $lowestTier ? '(mulai Rp '.number_format($lowestTier->amount, 0, ',', '.').')' : '' }}
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($tiers->take(2) as $tier)
                                            <span class="rounded bg-white px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-800 ring-1 ring-amber-400/40 dark:bg-slate-900 dark:text-slate-200">
                                                &ge;{{ $tier->min_qty }} &rarr; Rp {{ number_format($tier->amount, 0, ',', '.') }}
                                            </span>
                                        @endforeach
                                        @if ($tiers->count() > 2)
                                            <span class="text-[10px] font-semibold text-amber-700 dark:text-amber-300">+{{ $tiers->count() - 2 }} tier</span>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <div class="mt-auto flex items-center justify-between pt-3 text-[11px] text-slate-500">
                                <span>Stok: <strong class="font-mono text-slate-700 dark:text-slate-300">{{ number_format($product->stock, 0, ',', '.') }}</strong></span>
                                <span class="font-mono">{{ number_format($product->weight_gram / 1000, 1, ',', '.') }} kg</span>
                            </div>

                            @if ($sellable)
                                <div class="mt-3 border-t border-slate-100 pt-3 dark:border-slate-800">
                                    @auth
                                        <button
                                            type="button"
                                            wire:click="addToCart({{ $product->id }})"
                                            wire:loading.attr="disabled"
                                            class="w-full cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-amber-500 hover:text-slate-950 dark:bg-amber-500 dark:text-slate-950 dark:hover:bg-amber-400"
                                        >
                                            + Keranjang
                                        </button>
                                    @else
                                        <a
                                            href="{{ route('login') }}"
                                            wire:navigate
                                            class="block w-full rounded-md border border-slate-300 px-3 py-1.5 text-center text-xs font-bold text-slate-700 transition hover:border-amber-500 hover:text-amber-700 dark:border-slate-700 dark:text-slate-300"
                                        >
                                            Masuk untuk Belanja
                                        </a>
                                    @endauth
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="pt-2">
                {{ $this->products->links() }}
            </div>
        @else
            <x-empty-state
                title="Produk Tidak Ditemukan"
                description="Coba ubah kata kunci pencarian, kategori, atau pilihan toko."
            />
        @endif
    @endif
</div>