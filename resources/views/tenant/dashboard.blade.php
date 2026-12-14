<x-layouts.tenant title="Dashboard Toko Grosir" :tenant="$tenant">
        <div class="space-y-6">
        <!-- Store Header -->
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">{{ $tenant->name }}</h1>
                    <x-status-badge :status="$tenant->status === 'aktif' ? 'active' : 'suspended'">
                        {{ $tenant->status === 'aktif' ? 'Mitra Aktif' : 'Mitra Nonaktif' }}
                    </x-status-badge>
                </div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Slug Toko: <span class="font-mono font-semibold text-amber-700 dark:text-amber-400">{{ $tenant->slug }}</span>
                </p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('tenant.products.manager', ['tenant' => $tenant]) }}" wire:navigate>
                    <x-button variant="primary">+ Kelola Produk</x-button>
                </a>
            </div>
        </div>

        <!-- KPI Row -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Total SKU Aktif</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /></svg>
                    </span>
                </div>
                 <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-950 dark:text-slate-100">
                    {{ \App\Models\Product::query()->where('status', 'aktif')->count() }}
                </div>
                <div class="mt-1 text-[11px] text-slate-400">Aktif di Modul Katalog Produk</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Antrean Siap Kirim</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="1" y="3" width="15" height="13" /><polygon points="16 8 20 8 23 11 23 16 16 16 16 8" /><circle cx="5.5" cy="18.5" r="2.5" /><circle cx="18.5" cy="18.5" r="2.5" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-950 dark:text-slate-100">0</div>
                <div class="mt-1 text-[11px] text-slate-400">Aktif di Modul Ordering &amp; Pengiriman</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Omzet Bersih Toko</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2" /><line x1="2" y1="10" x2="22" y2="10" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-amber-700 dark:text-amber-400">Rp 0</div>
                <div class="mt-1 text-[11px] text-slate-400">Ringkasan omzet &amp; ekspor CSV toko</div>
            </div>
        </div>

        <x-empty-state
            title="Belum Ada Aktivitas Transaksi"
            description="Katalog produk grosir, manajemen pesanan masuk, dan input resi kargo akan aktif pada fase berikutnya."
        />
    </div>
</x-layouts.tenant>
