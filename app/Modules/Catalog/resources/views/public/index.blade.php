<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
    <title>Katalog Grosir — {{ config('app.name', 'Hub Toko Grosir') }}</title>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <header class="sticky top-0 z-20 border-b border-amber-500/40 bg-slate-950/95 text-white backdrop-blur-md">
        <div class="mx-auto flex min-h-14 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5" wire:navigate>
                <x-brand-mark size="sm" />
                <span class="text-sm font-extrabold tracking-tight text-white">HUB GROSIR</span>
            </a>
            <div class="flex items-center gap-3">
                <a href="{{ route('catalog.index') }}" class="text-xs font-bold text-amber-400" wire:navigate>Katalog</a>
                @auth
                    <livewire:ordering::cart-badge />
                    <x-account-menu variant="dark" />
                @else
                    <a href="{{ route('login') }}" class="rounded-md bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-950 hover:bg-amber-400" wire:navigate>Masuk</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                    Katalog Produk Grosir
                </h1>
                <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">
                    Bandingkan harga normal dan tier kuantitas grosir lintas mitra toko terverifikasi.
                </p>
            </div>
        </div>

        <livewire:catalog::public-catalog />
    </main>

    @fluxScripts
</body>
</html>