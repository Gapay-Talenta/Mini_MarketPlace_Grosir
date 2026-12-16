<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
    <head>
        @include('partials.head', ['title' => 'Beranda'])
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
        <!-- Navbar -->
        <header class="sticky top-0 z-20 border-b border-amber-500/40 bg-slate-950/95 text-white backdrop-blur-md">
            <div class="mx-auto flex min-h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5" wire:navigate>
                    <x-brand-mark size="md" />
                    <span class="text-sm font-extrabold tracking-tight text-white">HUB TOKO GROSIR</span>
                </a>

                @if (Route::has('login'))
                    <nav class="flex items-center gap-2.5">
                        <a
                            href="{{ route('catalog.index') }}"
                            wire:navigate
                            class="hidden min-h-9 items-center rounded-md px-3 text-xs font-bold text-amber-400 transition-colors hover:text-amber-300 hover:underline sm:inline-flex"
                        >
                            Katalog Grosir
                        </a>
                        @auth
                            <a
                                href="{{ route('dashboard') }}"
                                wire:navigate
                                class="inline-flex min-h-9 items-center rounded-md bg-amber-500 px-4 text-xs font-bold text-slate-950 transition-colors hover:bg-amber-600 hover:text-white"
                            >
                                Masuk ke Dasbor
                            </a>
                        @else
                            <a
                                href="{{ route('login') }}"
                                wire:navigate
                                class="inline-flex min-h-9 items-center rounded-md border border-slate-700 px-3.5 text-xs font-bold text-slate-200 transition-colors hover:border-amber-500/70 hover:text-amber-400"
                            >
                                Masuk
                            </a>
                            @if (Route::has('register'))
                                <a
                                    href="{{ route('register') }}"
                                    wire:navigate
                                    class="inline-flex min-h-9 items-center rounded-md bg-amber-500 px-3.5 text-xs font-bold text-slate-950 transition-colors hover:bg-amber-600 hover:text-white"
                                >
                                    Daftar Pembeli
                                </a>
                            @endif
                        @endauth
                    </nav>
                @endif
            </div>
        </header>

        <!-- Hero -->
        <section class="relative overflow-hidden border-b border-slate-800 bg-slate-950 text-white">
            <div
                class="pointer-events-none absolute inset-0 opacity-[0.06]"
                style="background-image: linear-gradient(rgba(148,163,184,1) 1px, transparent 1px), linear-gradient(90deg, rgba(148,163,184,1) 1px, transparent 1px); background-size: 32px 32px;"
                aria-hidden="true"
            ></div>

            <div class="relative mx-auto grid max-w-6xl grid-cols-1 items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-12 lg:py-20">
                <div class="lg:col-span-7">
                    <span class="inline-flex items-center rounded-full border border-amber-400/30 bg-amber-500/15 px-3 py-1 font-mono text-[11px] font-semibold text-amber-300">
                        B2B Wholesale Multi-Tenant Platform
                    </span>
                    <h1 class="mt-4 text-3xl font-extrabold leading-tight tracking-tight text-white sm:text-4xl lg:text-5xl">
                        Belanja grosir lintas toko dalam satu keranjang terpadu.
                    </h1>
                    <p class="mt-4 max-w-2xl text-sm leading-relaxed text-slate-300 sm:text-base">
                        Temukan pemasok sembako dan kebutuhan usaha dengan potongan hingga 4 tier harga grosir otomatis, ongkir dihitung transparan per kilogram, dan pembayaran QRIS Dinamis satu tagihan.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        @auth
                            <a href="{{ route('dashboard') }}" wire:navigate>
                                <x-button variant="primary">Buka Dasbor Saya</x-button>
                            </a>
                        @else
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" wire:navigate>
                                    <x-button variant="primary">Daftar Sebagai Pembeli</x-button>
                                </a>
                            @endif
                            <a href="{{ route('store-applications.create') }}" wire:navigate>
                                <x-button variant="slate" class="border border-slate-700">Ajukan Mitra Toko</x-button>
                            </a>
                        @endauth
                        <a
                            href="{{ route('catalog.index') }}"
                            wire:navigate
                            class="inline-flex min-h-11 items-center rounded-md px-3 text-xs font-semibold text-amber-400 hover:text-amber-300 hover:underline"
                        >
                            Jelajahi Katalog Grosir &rarr;
                        </a>
                    </div>
                </div>

                <!-- Right Feature Panel -->
                <div class="lg:col-span-5">
                    <div class="rounded-2xl border border-slate-800 bg-slate-900/90 p-6 shadow-2xl">
                        <div class="mb-4 flex items-center justify-between border-b border-slate-800 pb-3">
                            <span class="text-xs font-bold text-slate-200">Kapabilitas Inti Platform</span>
                            <span class="font-mono text-[11px] text-amber-400">Modular Monolith</span>
                        </div>
                        <dl class="space-y-4 text-xs">
                            <div class="flex gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/15 font-mono text-xs font-bold text-amber-400">01</span>
                                <div>
                                    <dt class="font-bold text-white">4 Tier Harga Grosir Otomatis</dt>
                                    <dd class="mt-0.5 leading-relaxed text-slate-400">Harga satuan menyesuaikan otomatis berdasarkan jumlah kardus, karung, atau pack.</dd>
                                </div>
                            </div>
                            <div class="flex gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-500/15 font-mono text-xs font-bold text-emerald-400">02</span>
                                <div>
                                    <dt class="font-bold text-white">Pembayaran QRIS &amp; Webhook Idempoten</dt>
                                    <dd class="mt-0.5 leading-relaxed text-slate-400">Satu pembayaran QRIS gabungan untuk lintas toko dengan verifikasi signature &amp; snapshot komisi.</dd>
                                </div>
                            </div>
                            <div class="flex gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-500/15 font-mono text-xs font-bold text-sky-400">03</span>
                                <div>
                                    <dt class="font-bold text-white">Status Pesanan Real-Time (Laravel Reverb)</dt>
                                    <dd class="mt-0.5 leading-relaxed text-slate-400">Pembaruan status bayar, packing gudang, dan pengiriman langsung tampil di halaman pembeli &amp; toko.</dd>
                                </div>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </section>

        <!-- Portal Cards -->
        <main class="mx-auto max-w-6xl px-4 py-12 sm:px-6">
            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <x-status-badge status="pending">Portal Pembeli</x-status-badge>
                    <h2 class="mt-3 text-base font-extrabold text-slate-950 dark:text-slate-100">Belanja &amp; Lacak Kargo</h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                        Keranjang multi-toko tersimpan di Redis per akun, checkout atomik, dan pemantauan status pengiriman per sub-order secara real-time.
                    </p>
                </div>

                <div class="flex flex-col rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div>
                        <x-status-badge status="sky">Portal Mitra Toko</x-status-badge>
                        <h2 class="mt-3 text-base font-extrabold text-slate-950 dark:text-slate-100">Operasional Gudang Terisolasi</h2>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                            Kelola produk grosir, 4 tier harga, pemrosesan &amp; pengiriman pesanan, serta ringkasan omzet CSV secara terisolasi.
                        </p>
                    </div>
                    <a href="{{ route('store-applications.create') }}" wire:navigate class="mt-4 inline-flex items-center text-xs font-bold text-amber-600 hover:text-amber-700 hover:underline dark:text-amber-400">
                        Ajukan Jadi Mitra Toko &rarr;
                    </a>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <x-status-badge status="active">Portal Admin Hub</x-status-badge>
                    <h2 class="mt-3 text-base font-extrabold text-slate-950 dark:text-slate-100">Tata Kelola Mitra &amp; Komisi</h2>
                    <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                        Persetujuan pengajuan mitra toko, skema komisi berversi (effective-dated), verifikasi rekening, audit log, dan rekap CSV.
                    </p>
                </div>
            </div>
        </main>

        <footer class="border-t border-slate-200 bg-white py-6 text-center text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
            {{ config('app.name', 'Hub Toko Grosir') }} &middot; Platform Mini Marketplace Grosir Multi-Tenant
        </footer>

        @fluxScripts
    </body>
</html>
