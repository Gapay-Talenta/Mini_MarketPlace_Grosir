<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
    <title>{{ $product->name }} — {{ config('app.name', 'Hub Toko Grosir') }}</title>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <header class="sticky top-0 z-20 border-b border-amber-500/40 bg-slate-950/95 text-white backdrop-blur-md">
        <div class="mx-auto flex min-h-14 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5" wire:navigate>
                <x-brand-mark size="sm" />
                <span class="text-sm font-extrabold tracking-tight text-white">HUB GROSIR</span>
            </a>
            <div class="flex items-center gap-3">
                <a href="{{ route('catalog.index') }}" class="text-xs font-bold text-amber-400 hover:underline" wire:navigate>Katalog</a>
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
        <nav class="mb-4 flex flex-wrap items-center gap-2 text-xs text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
            <a href="{{ route('catalog.index') }}" class="hover:text-amber-600 hover:underline" wire:navigate>Katalog</a>
            <span>/</span>
            <a href="{{ route('customer.home', ['store' => $product->store->slug]) }}" class="hover:text-amber-600 hover:underline" wire:navigate>{{ $product->store->name }}</a>
            <span>/</span>
            <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $product->name }}</span>
        </nav>

        <livewire:catalog::product-detail :product-id="$product->id" />
    </main>

    @fluxScripts
</body>
</html>