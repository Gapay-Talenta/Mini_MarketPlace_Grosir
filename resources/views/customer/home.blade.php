<x-layouts.customer :title="'Toko: '.($store ?? $canteen ?? 'Mitra Grosir')">
    <div class="space-y-4">
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-status-badge status="pending">Toko Grosir</x-status-badge>
                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $store ?? $canteen ?? 'toko-demo' }}</span>
            </div>
            <h1 class="mt-3 text-lg font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                Katalog Produk Grosir
            </h1>
            <p class="mt-1 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                Pemesanan grosir dengan tier harga kuantitas bertingkat dan kalkulasi ongkos kirim berbasis berat barang.
            </p>
        </div>

        <x-empty-state
            title="Katalog Produk Segera Hadir"
            description="Daftar produk dengan satuan jual dus/karung dan hingga 4 tier harga grosir akan ditampilkan pada fase katalog."
        />
    </div>
</x-layouts.customer>
