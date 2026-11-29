@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        <div class="flex min-h-svh flex-col items-center justify-center p-4 sm:p-6 md:p-10">
            <div class="grid w-full max-w-[880px] grid-cols-1 overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xl shadow-slate-900/10 lg:min-h-[540px] lg:grid-cols-12 dark:border-slate-800 dark:bg-slate-900">
                <!-- Panel Kiri: Branding Industrial Slate & Safety Amber -->
                <aside class="relative hidden flex-col justify-between gap-6 overflow-hidden border-e-[3px] border-amber-500 bg-slate-950 p-8 text-white lg:col-span-5 lg:flex">
                    <div
                        class="pointer-events-none absolute inset-0 opacity-[0.06]"
                        style="background-image: linear-gradient(rgba(148,163,184,1) 1px, transparent 1px), linear-gradient(90deg, rgba(148,163,184,1) 1px, transparent 1px); background-size: 28px 28px;"
                        aria-hidden="true"
                    ></div>
                    <div
                        class="pointer-events-none absolute -bottom-16 -right-16 h-48 w-48 rounded-full bg-amber-500/15 blur-2xl"
                        aria-hidden="true"
                    ></div>

                    <a href="{{ route('home') }}" class="group relative z-10 inline-flex items-center gap-2.5" wire:navigate>
                        <x-brand-mark size="md" />
                        <span class="text-sm font-extrabold tracking-tight text-white transition-colors group-hover:text-amber-400">
                            HUB TOKO GROSIR
                        </span>
                    </a>

                    <div class="relative z-10 flex flex-1 flex-col justify-between gap-6 py-2">
                        @isset($aside)
                            {{ $aside }}
                        @else
                            <div class="my-auto space-y-3">
                                <h2 class="text-2xl font-extrabold leading-snug tracking-tight text-white">
                                    Platform grosir multi-toko yang aman dan terintegrasi.
                                </h2>
                                <p class="text-xs leading-relaxed text-slate-300">
                                    Kelola akun pembeli, toko grosir mitra, dan pemantauan transaksi dalam satu sistem terpadu.
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <span class="inline-flex items-center rounded-full border border-amber-400/30 bg-amber-500/15 px-2.5 py-1 text-[11px] font-semibold text-amber-300">
                                    Tier Grosir
                                </span>
                                <span class="inline-flex items-center rounded-full border border-amber-400/30 bg-amber-500/15 px-2.5 py-1 text-[11px] font-semibold text-amber-300">
                                    Multi-Toko
                                </span>
                                <span class="inline-flex items-center rounded-full border border-amber-400/30 bg-amber-500/15 px-2.5 py-1 text-[11px] font-semibold text-amber-300">
                                    Notifikasi WhatsApp
                                </span>
                            </div>
                        @endisset
                    </div>
                </aside>

                <!-- Panel Kanan: Form Autentikasi -->
                <main class="flex flex-col bg-white p-6 sm:p-9 lg:col-span-7 dark:bg-slate-900">
                    <div class="mb-6 flex items-center justify-between lg:hidden">
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5" wire:navigate>
                            <x-brand-mark size="sm" />
                            <span class="text-sm font-extrabold tracking-tight text-slate-950 dark:text-white">
                                HUB TOKO GROSIR
                            </span>
                        </a>
                    </div>

                    <div class="flex flex-1 flex-col justify-center">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
