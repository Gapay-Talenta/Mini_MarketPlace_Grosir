@php
    $orderCode = $order->orderCode();
@endphp

<x-layouts.customer :title="'Pembayaran QRIS '.$orderCode">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-400">
                Pembayaran Gabungan QRIS Dinamis
            </p>
            <h1 class="mt-0.5 font-mono text-2xl font-black tracking-tight text-slate-950 dark:text-slate-100">
                {{ $orderCode }}
            </h1>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                Satu pembayaran untuk {{ $order->subOrders->count() }} sub-order toko grosir.
            </p>
        </div>

        <a
            href="{{ route('orders.show', ['order' => $order->id]) }}"
            wire:navigate
            class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400"
        >
            &larr; Kembali ke Detail Pesanan
        </a>
    </div>

    <livewire:payments::order-payment :order-id="$order->id" />
</x-layouts.customer>
