@props(['title' => 'Portal Toko Grosir', 'tenant' => null])
@php
    $activeTenant = $tenant ?? request()->route('tenant');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div x-data="{ open: false }" class="flex min-h-screen">
        <!-- Mobile Backdrop -->
        <div
            x-cloak
            x-show="open"
            x-transition.opacity.duration.150ms
            @click="open = false"
            class="fixed inset-0 z-10 bg-slate-950/50 backdrop-blur-xs lg:hidden"
            aria-hidden="true"
        ></div>

        <!-- Sidebar Mitra Toko (Industrial Slate) -->
        <aside
            :class="open ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-20 flex w-64 flex-col border-r border-slate-800 bg-slate-950 p-4 text-white transition-transform duration-200 lg:static lg:translate-x-0"
        >
            <div class="mb-5 flex items-center justify-between border-b border-slate-800 pb-4">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5" wire:navigate>
                    <x-brand-mark size="sm" />
                    <span class="text-sm font-extrabold tracking-tight text-white">NIAGROS</span>
                </a>
                <span class="rounded-full border border-amber-400/30 bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-300">
                    Mitra Toko
                </span>
            </div>

                        <nav class="flex flex-1 flex-col gap-1 text-xs font-semibold">
                <a
                    href="{{ $activeTenant ? route('tenant.dashboard', ['tenant' => $activeTenant]) : '#' }}"
                    @class([
                        'flex items-center gap-2.5 rounded-md px-3 py-2.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('tenant.dashboard'),
                        'text-slate-300 hover:bg-slate-900 hover:text-white' => ! request()->routeIs('tenant.dashboard'),
                    ])
                    wire:navigate
                >
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="9" /><rect x="14" y="3" width="7" height="5" /><rect x="14" y="12" width="7" height="9" /><rect x="3" y="16" width="7" height="5" />
                    </svg>
                    <span>Dashboard Toko</span>
                </a>
                <a
                    href="{{ $activeTenant ? route('tenant.products.manager', ['tenant' => $activeTenant]) : '#' }}"
                    @class([
                        'flex items-center gap-2.5 rounded-md px-3 py-2.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('tenant.products.manager'),
                        'text-slate-300 hover:bg-slate-900 hover:text-white' => ! request()->routeIs('tenant.products.manager'),
                    ])
                    wire:navigate
                >
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                    </svg>
                    <span>Produk &amp; Tier</span>
                </a>
                <a
                    href="{{ $activeTenant ? route('tenant.orders.index', ['tenant' => $activeTenant]) : '#' }}"
                    @class([
                        'flex items-center gap-2.5 rounded-md px-3 py-2.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('tenant.orders.*'),
                        'text-slate-300 hover:bg-slate-900 hover:text-white' => ! request()->routeIs('tenant.orders.*'),
                    ])
                    wire:navigate
                >
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="1" y="3" width="15" height="13" /><polygon points="16 8 20 8 23 11 23 16 16 16 16 8" /><circle cx="5.5" cy="18.5" r="2.5" /><circle cx="18.5" cy="18.5" r="2.5" />
                    </svg>
                    <span>Pesanan &amp; Kirim</span>
                </a>
            </nav>

            <div class="border-t border-slate-800 pt-3.5 text-[11px] text-slate-400">
                <div class="font-semibold text-slate-300">Portal Tenant Terisolasi</div>
                <div class="mt-0.5 text-slate-500">Niagros &middot; niagros.my.id</div>
            </div>
        </aside>

        <!-- Main Body -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-10 flex min-h-14 items-center gap-3 border-b border-slate-200/80 bg-white/95 px-4 backdrop-blur-md sm:px-6 dark:border-slate-800 dark:bg-slate-900/95">
                <button
                    type="button"
                    @click="open = !open"
                    class="inline-flex min-h-10 min-w-10 cursor-pointer items-center justify-center rounded-md text-slate-600 transition-colors hover:bg-slate-100 lg:hidden dark:text-slate-300 dark:hover:bg-slate-800"
                    aria-label="Toggle sidebar"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6" /><line x1="3" y1="12" x2="21" y2="12" /><line x1="3" y1="18" x2="21" y2="18" />
                    </svg>
                </button>
                <span class="truncate text-sm font-bold text-slate-900 dark:text-slate-100">{{ $title }}</span>
                <div class="ms-auto flex items-center gap-3">
                    @isset($headerRight)
                        {{ $headerRight }}
                    @endisset
                    <x-account-menu variant="light" />
                </div>
            </header>

            <main class="flex-1 p-5 sm:p-6">
                {{ $slot }}
            </main>
        </div>
    </div>
    @fluxScripts
</body>
</html>
