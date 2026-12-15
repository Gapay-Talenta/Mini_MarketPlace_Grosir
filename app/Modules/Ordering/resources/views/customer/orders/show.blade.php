@php
    $orderStatusMap = [
        'pending_payment' => ['badge' => 'pending', 'label' => 'Menunggu Pembayaran'],
        'paid' => ['badge' => 'sky', 'label' => 'Sudah Dibayar'],
        'completed' => ['badge' => 'active', 'label' => 'Selesai'],
        'expired' => ['badge' => 'suspended', 'label' => 'Kedaluwarsa'],
        'cancelled' => ['badge' => 'suspended', 'label' => 'Dibatalkan'],
    ];

    $subOrderStatusMap = [
        'pending_payment' => ['badge' => 'pending', 'label' => 'Menunggu Pembayaran'],
        'paid' => ['badge' => 'sky', 'label' => 'Dibayar'],
        'processing' => ['badge' => 'sky', 'label' => 'Diproses Toko'],
        'shipped' => ['badge' => 'sky', 'label' => 'Sedang Dikirim'],
        'completed' => ['badge' => 'active', 'label' => 'Diterima / Selesai'],
        'expired' => ['badge' => 'suspended', 'label' => 'Kedaluwarsa'],
        'cancelled' => ['badge' => 'suspended', 'label' => 'Dibatalkan'],
    ];

    $orderMeta = $orderStatusMap[$order->status] ?? ['badge' => 'default', 'label' => $order->status];
    $orderCode = 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
@endphp

<x-layouts.customer :title="'Detail Pesanan '.$orderCode">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="font-mono text-2xl font-black tracking-tight text-slate-950 dark:text-slate-100">
                    {{ $orderCode }}
                </h1>
                <x-status-badge :status="$orderMeta['badge']">{{ $orderMeta['label'] }}</x-status-badge>
            </div>
            <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                Dibuat pada {{ $order->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                &middot; {{ $order->subOrders->count() }} sub-order toko grosir
            </p>
        </div>

        <a href="{{ route('orders.index') }}" class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
            &larr; Kembali ke Riwayat Pesanan
        </a>
    </div>

    @if (session('order_created'))
        <div class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ session('order_created') }}
        </div>
    @endif

    @if (session('order_cancelled'))
        <div class="mb-5 rounded-lg border border-slate-200 bg-slate-100 px-4 py-3 text-xs font-semibold text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
            {{ session('order_cancelled') }}
        </div>
    @endif

    @if (session('order_error'))
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
            {{ session('order_error') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <!-- Kolom Kiri: Alamat Snapshot & Rincian Sub-Order -->
        <div class="space-y-5 lg:col-span-8">
            @if ($order->shippingAddress)
                <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-3 text-xs font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Alamat Pengiriman
                    </h2>
                    <div class="space-y-1 text-sm text-slate-800 dark:text-slate-200">
                        <p class="font-bold text-slate-950 dark:text-white">
                            {{ $order->shippingAddress->receiver_name }}
                            <span class="ms-2 font-mono text-xs font-semibold text-slate-500">{{ $order->shippingAddress->phone }}</span>
                        </p>
                        <p class="leading-relaxed text-slate-700 dark:text-slate-300">
                            {{ $order->shippingAddress->address_line }}
                        </p>
                        <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">
                            {{ $order->shippingAddress->city }}, {{ $order->shippingAddress->postal_code }}
                        </p>
                        @if ($order->shippingAddress->notes)
                            <p class="mt-2 rounded-md bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-950/50 dark:text-slate-400">
                                <span class="font-bold">Catatan:</span> {{ $order->shippingAddress->notes }}
                            </p>
                        @endif
                    </div>
                </section>
            @endif

            <!-- Daftar Sub-Order per Toko -->
            @foreach ($order->subOrders as $subOrder)
                @php
                    $subMeta = $subOrderStatusMap[$subOrder->status] ?? ['badge' => 'default', 'label' => $subOrder->status];
                    $billableKg = $subOrder->total_weight_gram > 0
                        ? max(1, (int) ceil($subOrder->total_weight_gram / 1000))
                        : 0;
                @endphp
                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-950/60">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                            <h3 class="text-sm font-extrabold text-slate-900 dark:text-slate-100">
                                {{ $subOrder->store?->name ?? 'Toko #'.$subOrder->store_id }}
                            </h3>
                        </div>
                        <x-status-badge :status="$subMeta['badge']">{{ $subMeta['label'] }}</x-status-badge>
                    </div>

                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($subOrder->items as $item)
                            <li class="flex items-start justify-between gap-4 px-5 py-3.5 text-sm">
                                <div class="min-w-0 space-y-1">
                                    <p class="font-bold text-slate-900 dark:text-slate-100">{{ $item->product_name }}</p>
                                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
                                        <span class="font-mono font-semibold">
                                            {{ $item->qty }} {{ $item->sales_unit }} &times; Rp {{ number_format($item->price_amount, 0, ',', '.') }}
                                        </span>
                                        @if ($item->price_type === 'grosir')
                                            <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-extrabold text-amber-900 dark:bg-amber-950/70 dark:text-amber-300">
                                                Tier Grosir &ge; {{ $item->min_qty }} {{ $item->sales_unit }}
                                            </span>
                                        @else
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                                                Harga Normal
                                            </span>
                                        @endif
                                        <span class="text-[11px] text-slate-400">
                                            &middot; {{ number_format($item->weight_gram * $item->qty, 0, ',', '.') }} g
                                        </span>
                                    </div>
                                </div>

                                <div class="shrink-0 font-mono text-sm font-black text-slate-950 dark:text-slate-100">
                                    Rp {{ number_format($item->line_total, 0, ',', '.') }}
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50/70 px-5 py-3 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                        <div class="text-slate-600 dark:text-slate-400">
                            Ongkir ({{ $billableKg }} kg &times; Rp {{ number_format($subOrder->rate_per_kg, 0, ',', '.') }}):
                            <strong class="font-mono text-slate-800 dark:text-slate-200">Rp {{ number_format($subOrder->shipping_fee, 0, ',', '.') }}</strong>
                        </div>
                        <div class="font-bold text-slate-800 dark:text-slate-100">
                            Total Sub-Order: <span class="font-mono text-sm font-black">Rp {{ number_format($subOrder->total, 0, ',', '.') }}</span>
                        </div>
                    </div>

                    @if (in_array($subOrder->status, ['processing', 'shipped', 'completed'], true))
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-5 py-3 text-xs dark:border-slate-800 dark:bg-slate-900">
                            <div class="text-slate-600 dark:text-slate-300">
                                @if ($subOrder->status === 'processing')
                                    <span class="font-semibold text-sky-700 dark:text-sky-400">Toko sedang menyiapkan &amp; mengemas barang pesanan Anda.</span>
                                @elseif ($subOrder->status === 'shipped')
                                    <span class="font-semibold text-sky-700 dark:text-sky-400">
                                        Dikirim {{ $subOrder->shipped_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                        @if ($subOrder->estimate_days)
                                            &middot; Estimasi tiba {{ $subOrder->estimate_days }} hari
                                        @endif
                                    </span>
                                @elseif ($subOrder->status === 'completed')
                                    <span class="font-semibold text-emerald-700 dark:text-emerald-400">
                                        Pesanan diterima pada {{ $subOrder->completed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    </span>
                                @endif
                            </div>

                            @if ($subOrder->status === 'shipped')
                                <form
                                    method="POST"
                                    action="{{ route('orders.sub-orders.confirm-receipt', ['order' => $order->id, 'subOrderId' => $subOrder->id]) }}"
                                    onsubmit="return confirm('Pastikan barang sudah diterima dengan baik. Konfirmasi pesanan diterima sekarang?');"
                                >
                                    @csrf
                                    <x-button type="submit" variant="primary" data-test="confirm-receipt-{{ $subOrder->id }}">
                                        Konfirmasi Pesanan Diterima
                                    </x-button>
                                </form>
                            @endif
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        <!-- Kolom Kanan: Ringkasan Tagihan & Aksi Pembayaran -->
        <aside class="lg:col-span-4">
            <div class="sticky top-20 space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                    Ringkasan Tagihan
                </h2>

                <dl class="space-y-2.5 border-y border-slate-200 py-4 text-xs dark:border-slate-800">
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Subtotal Produk</dt>
                        <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                            Rp {{ number_format($order->subtotal, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-slate-500">Total Ongkir</dt>
                        <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                            Rp {{ number_format($order->shipping_total, 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>

                <div class="flex items-baseline justify-between">
                    <span class="text-sm font-bold text-slate-800 dark:text-slate-100">Grand Total</span>
                    <span class="font-mono text-2xl font-black text-slate-950 dark:text-white">
                        Rp {{ number_format($order->grand_total, 0, ',', '.') }}
                    </span>
                </div>

                @if ($order->status === 'pending_payment')
                    <div class="space-y-3 rounded-lg border border-amber-200 bg-amber-50/80 p-3.5 text-xs leading-relaxed text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                        <div>
                            <p class="font-extrabold">Menunggu Pembayaran QRIS</p>
                            <p class="mt-1">
                                Selesaikan satu tagihan QRIS dinamis untuk seluruh sub-order toko pada pesanan ini.
                            </p>
                            @if ($order->payment?->latestAttempt?->expires_at)
                                <p class="mt-1 font-mono text-[11px] font-semibold">
                                    Batas bayar: {{ $order->payment->latestAttempt->expires_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                </p>
                            @endif
                        </div>

                        <div class="space-y-2 pt-1">
                            <a href="{{ route('orders.pay', ['order' => $order->id]) }}" wire:navigate class="block">
                                <x-button variant="primary" class="w-full" data-test="pay-now-button">
                                    Bayar Sekarang via QRIS &rarr;
                                </x-button>
                            </a>

                            <form
                                method="POST"
                                action="{{ route('orders.cancel', ['order' => $order->id]) }}"
                                onsubmit="return confirm('Yakin ingin membatalkan pesanan ini? Stok produk akan dikembalikan otomatis.');"
                            >
                                @csrf
                                <button
                                    type="submit"
                                    data-test="cancel-order-form-button"
                                    class="flex min-h-9 w-full items-center justify-center rounded-md border border-rose-200 bg-white px-3 text-xs font-bold text-rose-700 transition hover:bg-rose-50 dark:border-rose-900/60 dark:bg-slate-900 dark:text-rose-300 dark:hover:bg-rose-950/40"
                                >
                                    Batalkan Pesanan
                                </button>
                            </form>
                        </div>
                    </div>
                @elseif (in_array($order->status, ['paid', 'completed'], true))
                    <div class="rounded-lg border border-emerald-200 bg-emerald-50/80 px-3.5 py-3 text-xs leading-relaxed text-emerald-950 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200">
                        <p class="font-extrabold">Pembayaran QRIS Terverifikasi</p>
                        @if ($order->payment?->settled_at)
                            <p class="mt-1 font-mono text-[11px]">
                                Lunas {{ $order->payment->settled_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            </p>
                        @endif
                    </div>
                @elseif ($order->status === 'expired')
                    <div class="rounded-lg border border-rose-200 bg-rose-50/80 px-3.5 py-3 text-xs leading-relaxed text-rose-950 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200">
                        <p class="font-extrabold">Pesanan Kedaluwarsa</p>
                        <p class="mt-1">Tagihan QRIS melewati batas waktu pembayaran dan stok produk telah dikembalikan otomatis.</p>
                    </div>
                @elseif ($order->status === 'cancelled')
                    <div class="rounded-lg border border-slate-200 bg-slate-100 px-3.5 py-3 text-xs leading-relaxed text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                        <p class="font-extrabold">Pesanan Dibatalkan</p>
                        <p class="mt-1">Pesanan dibatalkan sebelum dibayar dan stok produk telah dikembalikan otomatis.</p>
                    </div>
                @endif
            </div>
        </aside>
    </div>

    @auth
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (typeof window.Echo === 'undefined') {
                    return;
                }

                window.Echo.private('user.{{ (int) auth()->id() }}')
                    .listen('.OrderStatusUpdated', (payload) => {
                        if (Number(payload?.order_id) === {{ (int) $order->id }}) {
                            window.location.reload();
                        }
                    });
            });
        </script>
    @endauth
</x-layouts.customer>
