<x-layouts.tenant :title="'Produk & Tier — '.$tenant->name" :tenant="$tenant">
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                    Produk &amp; Tier Harga Grosir
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Toko: <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $tenant->name }}</span>
                </p>
            </div>
            <a href="{{ route('customer.home', ['store' => $tenant->slug]) }}" class="text-xs font-semibold text-amber-700 underline hover:text-amber-800 dark:text-amber-400" target="_blank" rel="noopener">
                Lihat Etalase Publik &rarr;
            </a>
        </div>

        <livewire:catalog::product-manager :store-id="$tenant->id" />
    </div>
</x-layouts.tenant>