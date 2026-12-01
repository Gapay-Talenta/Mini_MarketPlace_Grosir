<x-layouts.customer title="Keranjang Belanja">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                Keranjang Belanja Grosir
            </h1>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                Item dikelompokkan per toko grosir. Harga tier, stok, dan estimasi ongkir direvalidasi otomatis dari data terbaru.
            </p>
        </div>

        <a href="{{ route('catalog.index') }}" class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
            &larr; Lanjut Belanja di Katalog
        </a>
    </div>

    <livewire:ordering::cart />
</x-layouts.customer>
