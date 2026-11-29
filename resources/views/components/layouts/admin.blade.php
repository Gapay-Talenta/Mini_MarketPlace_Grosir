@props(['title' => 'Admin Platform'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div class="flex min-h-screen flex-col">
        <!-- Topbar Admin Hub -->
        <header class="sticky top-0 z-20 flex min-h-14 flex-wrap items-center gap-3 border-b border-amber-500/40 bg-slate-950/95 px-4 py-2 text-white backdrop-blur-md sm:px-6">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5" wire:navigate>
                <x-brand-mark size="sm" />
                <span class="text-sm font-extrabold tracking-tight text-white">HUB TOKO GROSIR</span>
            </a>
            <span class="rounded-full border border-amber-400/30 bg-amber-500/15 px-2 py-0.5 text-[10px] font-bold text-amber-300">
                Admin Hub
            </span>

            <nav class="ms-1 flex items-center gap-1 text-xs font-semibold">
                <a
                    href="{{ route('admin.dashboard') }}"
                    wire:navigate
                    @class([
                        'rounded-md px-3 py-1.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('admin.dashboard'),
                        'text-slate-300 hover:bg-white/10 hover:text-white' => ! request()->routeIs('admin.dashboard'),
                    ])
                >
                    Dashboard
                </a>
                <a
                    href="{{ route('admin.stores.index') }}"
                    wire:navigate
                    @class([
                        'rounded-md px-3 py-1.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('admin.stores.*'),
                        'text-slate-300 hover:bg-white/10 hover:text-white' => ! request()->routeIs('admin.stores.*'),
                    ])
                >
                    Mitra Toko
                </a>
                <a
                    href="{{ route('admin.store-applications.index') }}"
                    wire:navigate
                    @class([
                        'rounded-md px-3 py-1.5 transition-colors',
                        'bg-amber-500/15 font-bold text-amber-400' => request()->routeIs('admin.store-applications.*'),
                        'text-slate-300 hover:bg-white/10 hover:text-white' => ! request()->routeIs('admin.store-applications.*'),
                    ])
                >
                    Pengajuan Toko
                </a>
            </nav>

            <div class="ms-auto flex items-center gap-3">
                @isset($headerRight)
                    {{ $headerRight }}
                @endisset
                <x-account-menu variant="dark" />
            </div>
        </header>

        <!-- Main Body -->
        <main class="mx-auto w-full max-w-6xl flex-1 p-5 sm:p-6">
            {{ $slot }}
        </main>
    </div>
    @fluxScripts
</body>
</html>
