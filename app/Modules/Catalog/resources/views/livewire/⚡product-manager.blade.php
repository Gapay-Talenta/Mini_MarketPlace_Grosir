<?php

use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Store;
use App\Models\StoreAdmin;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Catalog\Services\ProductPhotoStore;
use App\Modules\Catalog\Services\ProductStockService;
use App\Modules\Catalog\Services\WholesalePriceResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Manajer produk & tier harga grosir milik portal tenant.
 * booted() memverifikasi keanggotaan store_admins dan mengisi TenantContext
 * pada SETIAP request Livewire agar isolasi multi-tenant selalu aktif.
 */
new class extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $storeId = 0;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $category = 'bahan_pangan';

    public string $salesUnit = 'kardus';

    public string $description = '';

    public int $weightGram = 1000;

    public int $stock = 0;

    public int $normalPrice = 0;

    /** @var list<array{min_qty: int|string, amount: int|string}> */
    public array $tiers = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $photo = null;

    public string $search = '';

    public string $filterCategory = '';

    public string $filterStatus = '';

    public function mount(int $storeId): void
    {
        $this->storeId = $storeId;
    }

    public function booted(): void
    {
        $user = Auth::user();
        $isMember = $user !== null
            && $user->isActive()
            && $user->hasVerifiedEmail()
            && StoreAdmin::query()
                ->where('user_id', $user->id)
                ->where('store_id', $this->storeId)
                ->exists();

        abort_unless($isMember, 403);

        $store = Store::query()->findOrFail($this->storeId);
        abort_unless($store->isActive(), 403);

        app(TenantContext::class)->set($store);
    }

    public function dehydrate(): void
    {
        app(TenantContext::class)->clear();
    }

    /**
     * @return Collection<int, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        $sanitizedSearch = addcslashes(Str::limit(trim($this->search), 100, ''), '%_\\');

        return Product::query()
            ->with(['prices' => fn ($query) => $query->orderBy('price_type')->orderBy('min_qty')])
            ->when($sanitizedSearch !== '', fn ($query) => $query->where('name', 'like', '%'.$sanitizedSearch.'%'))
            ->when($this->filterCategory !== '', fn ($query) => $query->where('category', $this->filterCategory))
            ->when($this->filterStatus !== '', fn ($query) => $query->where('status', $this->filterStatus))
            ->orderByDesc('id')
            ->get();
    }

    public function addTierRow(): void
    {
        if (count($this->tiers) >= Product::MAX_WHOLESALE_TIERS) {
            return;
        }

        $this->tiers[] = ['min_qty' => '', 'amount' => ''];
    }

    public function removeTierRow(int $index): void
    {
        unset($this->tiers[$index]);
        $this->tiers = array_values($this->tiers);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', Rule::in(array_keys(Product::CATEGORIES))],
            'salesUnit' => ['required', 'string', Rule::in(array_keys(Product::SALES_UNITS))],
            'description' => ['nullable', 'string', 'max:2000'],
            'weightGram' => ['required', 'integer', 'min:1', 'max:5000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'normalPrice' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096'],
            'tiers' => ['array', 'max:'.Product::MAX_WHOLESALE_TIERS],
            'tiers.*.min_qty' => ['required', 'integer', 'min:2', 'max:1000000'],
            'tiers.*.amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nama produk',
            'category' => 'kategori',
            'salesUnit' => 'satuan jual',
            'description' => 'deskripsi',
            'weightGram' => 'berat (gram)',
            'stock' => 'stok',
            'normalPrice' => 'harga normal',
            'photo' => 'foto produk',
            'tiers.*.min_qty' => 'minimal qty tier',
            'tiers.*.amount' => 'harga tier',
        ];
    }

    public function saveProduct(): void
    {
        $data = $this->validate($this->rules());

        $rawTiers = [];
        foreach ($this->tiers as $tier) {
            $rawTiers[] = [
                'min_qty' => (int) $tier['min_qty'],
                'amount' => (int) $tier['amount'],
            ];
        }

        try {
            $normalizedTiers = app(WholesalePriceResolver::class)
                ->normalizeAndValidateTiers((int) $data['normalPrice'], $rawTiers);
        } catch (InvalidArgumentException $exception) {
            $this->addError('tiers', $exception->getMessage());

            return;
        }

        $photoStore = app(ProductPhotoStore::class);
        $activeStoreId = app(TenantContext::class)->id();
        $isEditing = $this->editingId !== null;
        $newPhotoPath = null;

        if ($this->photo !== null) {
            try {
                $newPhotoPath = $photoStore->store($this->photo, $activeStoreId);
            } catch (RuntimeException $exception) {
                $this->addError('photo', $exception->getMessage());

                return;
            }
        }

        try {
            DB::transaction(function () use ($data, $normalizedTiers, $photoStore, $activeStoreId, $isEditing, $newPhotoPath): void {
                if ($isEditing) {
                    /** @var Product $product */
                    $product = Product::query()->findOrFail((int) $this->editingId);
                    Gate::authorize('update', $product);

                    $before = $product->only(['name', 'category', 'sales_unit', 'weight_gram', 'stock', 'status']);
                    $oldPhotoPath = $product->photo_path;

                    if ($newPhotoPath !== null) {
                        $product->photo_path = $newPhotoPath;
                    }

                    $product->forceFill([
                        'name' => $data['name'],
                        'category' => $data['category'],
                        'sales_unit' => $data['salesUnit'],
                        'description' => $data['description'] !== '' ? $data['description'] : null,
                        'weight_gram' => (int) $data['weightGram'],
                        'stock' => (int) $data['stock'],
                    ])->save();

                    $this->syncPrices($product, (int) $data['normalPrice'], $normalizedTiers);

                    app(AuditLogger::class)->record(
                        action: 'product.updated',
                        subjectType: Product::class,
                        subjectId: $product->id,
                        before: $before,
                        after: $product->only(['name', 'category', 'sales_unit', 'weight_gram', 'stock', 'status']),
                    );

                    if ($newPhotoPath !== null && $oldPhotoPath !== null) {
                        DB::afterCommit(static fn () => $photoStore->delete($oldPhotoPath, $activeStoreId));
                    }

                    return;
                }

                $product = new Product;
                $product->forceFill([
                    'name' => $data['name'],
                    'category' => $data['category'],
                    'sales_unit' => $data['salesUnit'],
                    'description' => $data['description'] !== '' ? $data['description'] : null,
                    'photo_path' => $newPhotoPath,
                    'weight_gram' => (int) $data['weightGram'],
                    'stock' => (int) $data['stock'],
                    'status' => 'aktif',
                ])->save();

                $this->syncPrices($product, (int) $data['normalPrice'], $normalizedTiers);

                app(AuditLogger::class)->record(
                    action: 'product.created',
                    subjectType: Product::class,
                    subjectId: $product->id,
                    after: $product->only(['name', 'category', 'sales_unit', 'weight_gram', 'stock', 'status']),
                );
            });
        } catch (Throwable $exception) {
            if ($newPhotoPath !== null) {
                $photoStore->delete($newPhotoPath, $activeStoreId);
            }

            throw $exception;
        }

        $this->resetForm();
        session()->flash('status', $isEditing ? 'Produk berhasil diperbarui.' : 'Produk baru berhasil ditambahkan.');
    }

    /**
     * @param  list<array{min_qty: int, amount: int}>  $normalizedTiers
     */
    private function syncPrices(Product $product, int $normalPrice, array $normalizedTiers): void
    {
        $activeStoreId = app(TenantContext::class)->id();

        ProductPrice::query()->updateOrCreate(
            [
                'store_id' => $activeStoreId,
                'product_id' => $product->id,
                'price_type' => 'normal',
                'min_qty' => null,
            ],
            ['amount' => $normalPrice]
        );

        ProductPrice::query()
            ->where('product_id', $product->id)
            ->where('price_type', 'grosir')
            ->delete();

        foreach ($normalizedTiers as $tier) {
            ProductPrice::query()->create([
                'store_id' => $activeStoreId,
                'product_id' => $product->id,
                'price_type' => 'grosir',
                'min_qty' => $tier['min_qty'],
                'amount' => $tier['amount'],
            ]);
        }
    }

    public function edit(int $productId): void
    {
        /** @var Product $product */
        $product = Product::query()->with('prices')->findOrFail($productId);
        Gate::authorize('view', $product);

        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->category = $product->category;
        $this->salesUnit = $product->sales_unit;
        $this->description = (string) $product->description;
        $this->weightGram = $product->weight_gram;
        $this->stock = $product->stock;
        $this->normalPrice = (int) ($product->prices->firstWhere('price_type', 'normal')?->amount ?? 0);
        $this->tiers = $product->prices
            ->where('price_type', 'grosir')
            ->sortBy('min_qty')
            ->values()
            ->map(fn (ProductPrice $tier): array => [
                'min_qty' => (int) $tier->min_qty,
                'amount' => $tier->amount,
            ])
            ->all();
        $this->photo = null;
        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function toggleStatus(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        Gate::authorize('update', $product);
        app(ProductStockService::class)->toggleAvailability($product);
        unset($this->products);
    }

    public function restock(int $productId, int $delta): void
    {
        if ($delta === 0 || $delta < -100000 || $delta > 100000) {
            $this->addError('stock', 'Nilai penyesuaian stok tidak valid.');

            return;
        }

        $product = Product::query()->findOrFail($productId);
        Gate::authorize('update', $product);

        try {
            app(ProductStockService::class)->adjust($product, $delta, 'Penyesuaian stok cepat');
        } catch (InvalidArgumentException $exception) {
            $this->addError('stock', $exception->getMessage());

            return;
        }

        unset($this->products);
        session()->flash('status', "Stok {$product->name} berhasil disesuaikan (+{$delta}).");
    }

    public function archive(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);
        Gate::authorize('update', $product);
        app(ProductStockService::class)->archive($product);
        unset($this->products);
        session()->flash('status', "Produk {$product->name} diarsipkan.");
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'name',
            'description',
            'weightGram',
            'stock',
            'normalPrice',
            'tiers',
            'photo',
        ]);
        $this->category = 'bahan_pangan';
        $this->salesUnit = 'kardus';
        $this->weightGram = 1000;
        $this->resetValidation();
        unset($this->products);
    }
};
?>

<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/50 dark:text-emerald-300">
            {{ session('status') }}
        </div>
    @endif

    <!-- Form Tambah / Ubah Produk & Tier Harga -->
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 dark:border-slate-800">
            <div>
                <h2 class="text-base font-extrabold text-slate-950 dark:text-slate-100">
                    {{ $editingId ? 'Ubah Produk & Tier Harga' : 'Tambah Produk Grosir Baru' }}
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Lengkapi satuan jual, berat per satuan (dasar ongkir), 1 harga normal, dan hingga {{ \App\Models\Product::MAX_WHOLESALE_TIERS }} tier grosir.
                </p>
            </div>
            @if ($editingId)
                <x-button variant="secondary" wire:click="cancelEdit">Batal Edit</x-button>
            @endif
        </div>

        <form wire:submit="saveProduct" class="mt-4 space-y-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div class="sm:col-span-2 lg:col-span-1">
                    <x-input name="name" label="Nama Produk" wire:model="name" placeholder="Contoh: Beras Ramos 50kg" />
                    @error('name') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="category" class="text-xs font-bold text-slate-700 dark:text-slate-200">Kategori</label>
                    <select id="category" wire:model="category" class="min-h-11 rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                        @foreach (\App\Models\Product::CATEGORIES as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="salesUnit" class="text-xs font-bold text-slate-700 dark:text-slate-200">Satuan Jual</label>
                    <select id="salesUnit" wire:model="salesUnit" class="min-h-11 rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                        @foreach (\App\Models\Product::SALES_UNITS as $code => $label)
                            <option value="{{ $code }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('salesUnit') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input name="normalPrice" label="Harga Normal (Rp / satuan)" type="number" min="1" wire:model="normalPrice" />
                    @error('normalPrice') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input name="weightGram" label="Berat per Satuan (gram)" type="number" min="1" wire:model="weightGram" />
                    @error('weightGram') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <x-input name="stock" label="Stok ({{ \App\Models\Product::SALES_UNITS[$salesUnit] ?? $salesUnit }})" type="number" min="0" wire:model="stock" />
                    @error('stock') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="description" class="text-xs font-bold text-slate-700 dark:text-slate-200">Deskripsi Produk</label>
                    <textarea id="description" rows="2" wire:model="description" placeholder="Spesifikasi isi kemasan, merek, atau catatan pengiriman..." class="mt-1.5 w-full rounded-md border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"></textarea>
                    @error('description') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="photo" class="text-xs font-bold text-slate-700 dark:text-slate-200">Foto Produk (JPG/PNG/WebP, maks 2 MB)</label>
                    <input id="photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="min-h-11 rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-700 file:me-3 file:rounded file:border-0 file:bg-slate-900 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300" />
                    <span wire:loading wire:target="photo" class="text-xs text-amber-600">Mengunggah pratinjau...</span>
                    @error('photo') <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <!-- Tier Harga Grosir (Maks 4) -->
            <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-800 dark:bg-slate-950/60">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                            Tier Harga Grosir ({{ count($tiers) }}/{{ \App\Models\Product::MAX_WHOLESALE_TIERS }})
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Minimal qty unik (&ge; 2) dengan harga khusus per satuan jual.
                        </p>
                    </div>
                    @if (count($tiers) < \App\Models\Product::MAX_WHOLESALE_TIERS)
                        <x-button variant="secondary" wire:click="addTierRow">+ Tambah Tier</x-button>
                    @endif
                </div>

                @error('tiers')
                    <p class="mt-2 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror

                @if (count($tiers) > 0)
                    <div class="mt-3 space-y-2.5">
                        @foreach ($tiers as $index => $tier)
                            <div wire:key="tier-row-{{ $index }}" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-12">
                                <div class="sm:col-span-4">
                                    <x-input
                                        name="tier-min-{{ $index }}"
                                        label="Minimal Qty ({{ $salesUnit }})"
                                        type="number"
                                        min="2"
                                        wire:model="tiers.{{ $index }}.min_qty"
                                        placeholder="Mis. 5"
                                    />
                                    @error("tiers.{$index}.min_qty") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-6">
                                    <x-input
                                        name="tier-amount-{{ $index }}"
                                        label="Harga Grosir (Rp / {{ $salesUnit }})"
                                        type="number"
                                        min="1"
                                        wire:model="tiers.{{ $index }}.amount"
                                        placeholder="Mis. 630000"
                                    />
                                    @error("tiers.{$index}.amount") <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <x-button variant="danger-outline" class="w-full" wire:click="removeTierRow({{ $index }})">Hapus</x-button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Produk' }}
                </x-button>
                @if ($editingId)
                    <x-button variant="secondary" wire:click="cancelEdit">Batal</x-button>
                @endif
            </div>
        </form>
    </section>

    <!-- Daftar Produk Toko -->
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-extrabold text-slate-950 dark:text-slate-100">Daftar Produk &amp; Stok</h2>
            <div class="flex flex-wrap gap-2">
                <input
                    type="search"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Cari nama produk..."
                    class="min-h-11 rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                />
                <select wire:model.live="filterCategory" class="min-h-11 rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                    <option value="">Semua Kategori</option>
                    @foreach (\App\Models\Product::CATEGORIES as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filterStatus" class="min-h-11 rounded-md border border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                    <option value="">Semua Status</option>
                    @foreach (\App\Models\Product::STATUSES as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
            <table class="w-full min-w-[56rem] text-left text-sm">
                <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:bg-slate-800/80 dark:text-slate-300">
                    <tr>
                        <th class="px-4 py-3">Produk</th>
                        <th class="px-4 py-3">Kategori &amp; Berat</th>
                        <th class="px-4 py-3">Harga Normal &amp; Tier Grosir</th>
                        <th class="px-4 py-3">Stok</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($this->products as $product)
                        @php
                            $normal = $product->prices->firstWhere('price_type', 'normal');
                            $tiersList = $product->prices->where('price_type', 'grosir')->sortBy('min_qty');
                            $badgeStatus = match ($product->status) {
                                'aktif' => 'active',
                                'habis' => 'suspended',
                                default => 'default',
                            };
                        @endphp
                        <tr wire:key="product-{{ $product->id }}">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($product->photoUrl())
                                        <img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="h-11 w-11 shrink-0 rounded-md object-cover ring-1 ring-slate-200 dark:ring-slate-700" />
                                    @else
                                        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-slate-100 text-xs font-extrabold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                            {{ Str::upper(Str::substr($product->name, 0, 2)) }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-900 dark:text-slate-100">{{ $product->name }}</div>
                                        <div class="text-xs text-slate-500">Satuan: {{ $product->salesUnitLabel() }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                <div class="font-semibold">{{ $product->categoryLabel() }}</div>
                                <div class="font-mono text-slate-400">{{ number_format($product->weight_gram, 0, ',', '.') }} g / {{ $product->sales_unit }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-mono font-bold text-slate-900 dark:text-slate-100">
                                    Rp {{ number_format((int) ($normal?->amount ?? 0), 0, ',', '.') }}
                                </div>
                                @if ($tiersList->isNotEmpty())
                                    <div class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($tiersList as $tier)
                                            <span class="rounded bg-amber-50 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-amber-800 ring-1 ring-amber-500/25 dark:bg-amber-950/50 dark:text-amber-300">
                                                &ge;{{ $tier->min_qty }}: Rp {{ number_format($tier->amount, 0, ',', '.') }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 font-mono font-bold {{ $product->stock <= 5 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-slate-100' }}">
                                {{ number_format($product->stock, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3">
                                <x-status-badge :status="$badgeStatus">{{ ucfirst($product->status) }}</x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex flex-wrap justify-end gap-2 text-xs font-semibold">
                                    <button type="button" wire:click="toggleStatus({{ $product->id }})" class="cursor-pointer rounded border border-slate-300 px-2.5 py-1.5 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                                        {{ $product->status === 'aktif' ? 'Tandai Habis' : 'Aktifkan' }}
                                    </button>
                                    <button type="button" wire:click="restock({{ $product->id }}, 10)" class="cursor-pointer rounded border border-slate-300 px-2.5 py-1.5 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                                        +10 Stok
                                    </button>
                                    <button type="button" wire:click="edit({{ $product->id }})" class="cursor-pointer rounded border border-amber-400 bg-amber-50 px-2.5 py-1.5 text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300">
                                        Edit
                                    </button>
                                    @if ($product->status !== 'arsip')
                                        <button type="button" wire:click="archive({{ $product->id }})" wire:confirm="Arsipkan produk {{ $product->name }}? Produk tidak akan tampil di katalog publik." class="cursor-pointer rounded border border-rose-300 px-2.5 py-1.5 text-rose-700 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-400">
                                            Arsip
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-4">
                                <x-empty-state title="Belum ada produk" description="Tambahkan produk grosir pertama Anda menggunakan formulir di atas." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>