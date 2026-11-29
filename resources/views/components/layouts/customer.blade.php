@props(['title' => 'Pembeli Grosir'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto flex min-h-screen w-full max-w-md flex-col border-x border-slate-200/80 bg-slate-50 shadow-xl shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900">
        <header class="sticky top-0 z-10 flex min-h-14 items-center gap-2.5 border-b border-amber-500/40 bg-slate-950/95 px-4 text-white backdrop-blur-md">
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2" wire:navigate>
                <x-brand-mark size="sm" />
                <span class="text-xs font-extrabold tracking-tight text-white">HUB GROSIR</span>
            </a>
            <span class="text-xs text-slate-600" aria-hidden="true">/</span>
            <span class="truncate text-xs font-semibold text-slate-300">{{ $title }}</span>
            <div class="ms-auto flex items-center gap-2">
                @isset($headerRight)
                    {{ $headerRight }}
                @endisset
                <x-account-menu variant="dark" />
            </div>
        </header>

        <main class="flex-1 p-4">
            {{ $slot }}
        </main>

        <footer class="border-t border-slate-200/80 bg-white px-4 py-4 text-center text-xs text-slate-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
            <div class="font-bold text-slate-800 dark:text-slate-200">{{ config('app.name', 'Hub Toko Grosir') }}</div>
            <div class="mt-0.5 text-[11px] text-slate-400">Platform Grosir Multi-Tenant Terpadu</div>
        </footer>
    </div>
    @fluxScripts
</body>
</html>
