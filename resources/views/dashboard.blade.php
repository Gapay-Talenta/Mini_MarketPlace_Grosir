@php
    $statusBadgeMap = [
        'pending_payment' => ['badge' => 'pending', 'label' => 'Menunggu Pembayaran'],
        'paid' => ['badge' => 'sky', 'label' => 'Sudah Dibayar'],
        'completed' => ['badge' => 'active', 'label' => 'Selesai'],
        'expired' => ['badge' => 'suspended', 'label' => 'Kedaluwarsa'],
        'cancelled' => ['badge' => 'suspended', 'label' => 'Dibatalkan'],
    ];
@endphp

<x-layouts.customer title="Dasbor Pembeli">
    <!-- Hero Ringkas Pembeli -->
    <section class="mb-6 rounded-2xl border border-slate-200 bg-slate-950 p-6 text-white shadow-sm dark:border-slate-800">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="font-mono text-[11px] font-bold uppercase tracking-wider text-amber-400">
                    Portal Pembeli Grosir
                </p>
                <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-white">
                    Halo, {{ $user->name }}
                </h1>
                <p class="mt-1 text-xs text-slate-300">
                    Jelajahi katalog grosir lintas toko, kelola keranjang multi-toko, dan pantau status pesanan Anda.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('catalog.index') }}" wire:navigate>
                    <x-button variant="primary">Jelajahi Katalog Grosir</x-button>
                </a>
                <a href="{{ route('cart.index') }}" wire:navigate>
                    <x-button variant="slate" class="border border-slate-700">
                        Keranjang ({{ $cartCount }})
                    </x-button>
                </a>
                <a href="{{ route('orders.index') }}" wire:navigate>
                    <x-button variant="slate" class="border border-slate-700">
                        Pesanan Saya
                    </x-button>
                </a>
            </div>
        </div>
    </section>

    <!-- Kartu KPI Pembeli -->
    <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <a
            href="{{ route('cart.index') }}"
            wire:navigate
            class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs transition hover:border-amber-400 dark:border-slate-800 dark:bg-slate-900"
        >
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Item di Keranjang</p>
            <p class="mt-2 font-mono text-3xl font-black text-slate-950 dark:text-white">{{ $cartCount }}</p>
            <p class="mt-1 text-[11px] text-amber-700 dark:text-amber-400">Buka keranjang &rarr;</p>
        </a>

        <a
            href="{{ route('orders.index') }}"
            wire:navigate
            class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs transition hover:border-amber-400 dark:border-slate-800 dark:bg-slate-900"
        >
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Menunggu Pembayaran</p>
            <p class="mt-2 font-mono text-3xl font-black text-amber-600 dark:text-amber-400">{{ $pendingOrders }}</p>
            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Pesanan belum dibayar</p>
        </a>

        <a
            href="{{ route('orders.index') }}"
            wire:navigate
            class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs transition hover:border-amber-400 dark:border-slate-800 dark:bg-slate-900"
        >
            <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Total Pesanan</p>
            <p class="mt-2 font-mono text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ $totalOrders }}</p>
            <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ $completedOrders }} selesai</p>
        </a>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <!-- Pesanan Terbaru -->
        <section class="space-y-4 lg:col-span-7">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                    Pesanan Terbaru
                </h2>
                <a href="{{ route('orders.index') }}" wire:navigate class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400">
                    Lihat Semua &rarr;
                </a>
            </div>

            @if ($recentOrders->isEmpty())
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <x-empty-state
                        title="Belum Ada Pesanan"
                        description="Mulai pilih produk grosir dari katalog untuk mendapatkan potongan tier kuantitas otomatis."
                    >
                        <x-slot:action>
                            <a href="{{ route('catalog.index') }}" wire:navigate>
                                <x-button variant="primary">Mulai Belanja</x-button>
                            </a>
                        </x-slot:action>
                    </x-empty-state>
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($recentOrders as $order)
                        @php
                            $meta = $statusBadgeMap[$order->status] ?? ['badge' => 'default', 'label' => $order->status];
                            $orderCode = 'ORD-'.str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
                        @endphp
                        <article class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-amber-400/70 dark:border-slate-800 dark:bg-slate-900">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-sm font-black text-slate-950 dark:text-white">{{ $orderCode }}</span>
                                    <x-status-badge :status="$meta['badge']">{{ $meta['label'] }}</x-status-badge>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ $order->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    &middot; {{ $order->subOrders->count() }} toko
                                </p>
                            </div>

                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-black text-slate-950 dark:text-white">
                                    Rp {{ number_format($order->grand_total, 0, ',', '.') }}
                                </span>
                                <a
                                    href="{{ route('orders.show', ['order' => $order->id]) }}"
                                    wire:navigate
                                    class="inline-flex min-h-9 items-center rounded-md bg-slate-900 px-3 text-xs font-bold text-white transition hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600"
                                >
                                    Detail
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- Mitra Toko Grosir Aktif -->
        <section class="space-y-4 lg:col-span-5">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                    Mitra Toko Grosir Aktif
                </h2>
                <a href="{{ route('catalog.index') }}" wire:navigate class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400">
                    Semua Produk &rarr;
                </a>
            </div>

            @if ($activeStores->isEmpty())
                <div class="rounded-xl border border-slate-200 bg-white p-6 text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
                    Belum ada mitra toko grosir aktif saat ini.
                </div>
            @else
                <div class="space-y-3">
                    @foreach ($activeStores as $store)
                        <a
                            href="{{ route('customer.home', ['store' => $store->slug]) }}"
                            wire:navigate
                            class="block rounded-xl border border-slate-200 bg-white p-4 shadow-2xs transition hover:border-amber-400 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                                    <h3 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ $store->name }}</h3>
                                </div>
                                <span class="text-xs font-bold text-amber-700 dark:text-amber-400">Kunjungi &rarr;</span>
                            </div>
                            @if ($store->description)
                                <p class="mt-1.5 line-clamp-2 text-xs text-slate-600 dark:text-slate-400">
                                    {{ $store->description }}
                                </p>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-layouts.customer>
