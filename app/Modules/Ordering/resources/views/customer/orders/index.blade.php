@php
    $statusBadgeMap = [
        'pending_payment' => ['badge' => 'pending', 'label' => 'Menunggu Pembayaran'],
        'paid' => ['badge' => 'sky', 'label' => 'Sudah Dibayar'],
        'completed' => ['badge' => 'active', 'label' => 'Selesai'],
        'expired' => ['badge' => 'suspended', 'label' => 'Kedaluwarsa'],
        'cancelled' => ['badge' => 'suspended', 'label' => 'Dibatalkan'],
    ];
@endphp

<x-layouts.customer title="Pesanan Saya">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                Riwayat Pesanan Saya
            </h1>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                Pantau status pembayaran gabungan dan pengiriman dari setiap toko grosir.
            </p>
        </div>

        <a href="{{ route('catalog.index') }}" class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
            &larr; Jelajahi Katalog Grosir
        </a>
    </div>

    @if ($orders->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Belum Ada Pesanan"
                description="Anda belum pernah membuat pesanan grosir. Mulai pilih produk dari katalog untuk membuat pesanan pertama."
            >
                <x-slot:action>
                    <a href="{{ route('catalog.index') }}" wire:navigate>
                        <x-button variant="primary">Belanja Sekarang</x-button>
                    </a>
                </x-slot:action>
            </x-empty-state>
        </div>
    @else
        <div class="space-y-4">
            @foreach ($orders as $order)
                @php
                    $meta = $statusBadgeMap[$order->status] ?? ['badge' => 'default', 'label' => $order->status];
                    $orderCode = 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
                @endphp
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs transition hover:border-amber-400/70 dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3.5 dark:border-slate-800">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-black text-slate-950 dark:text-white">{{ $orderCode }}</span>
                                <x-status-badge :status="$meta['badge']">{{ $meta['label'] }}</x-status-badge>
                            </div>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Dibuat {{ $order->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                &middot; {{ $order->subOrders->count() }} toko
                            </p>
                        </div>

                        <div class="text-right">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Grand Total</p>
                            <p class="font-mono text-lg font-black text-slate-950 dark:text-white">
                                Rp {{ number_format($order->grand_total, 0, ',', '.') }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-3.5 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                            @foreach ($order->subOrders as $subOrder)
                                <span class="rounded-md bg-slate-100 px-2.5 py-1 font-semibold dark:bg-slate-800">
                                    {{ $subOrder->store?->name ?? 'Toko #'.$subOrder->store_id }}
                                </span>
                            @endforeach
                        </div>

                        <a
                            href="{{ route('orders.show', ['order' => $order->id]) }}"
                            wire:navigate
                            class="inline-flex min-h-9 items-center rounded-md bg-slate-900 px-3.5 text-xs font-bold text-white transition hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600"
                        >
                            Lihat Detail Pesanan &rarr;
                        </a>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="mt-6">
            {{ $orders->links() }}
        </div>
    @endif
</x-layouts.customer>
