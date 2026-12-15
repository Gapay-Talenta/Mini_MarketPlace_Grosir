<x-layouts.customer title="Checkout Pesanan">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                Checkout Pesanan Grosir
            </h1>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                Lengkapi alamat pengiriman dan periksa rincian sub-order per toko sebelum mengunci pesanan.
            </p>
        </div>

        <a href="{{ route('cart.index') }}" class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
            &larr; Kembali ke Keranjang
        </a>
    </div>

    <livewire:ordering::checkout />
</x-layouts.customer>
