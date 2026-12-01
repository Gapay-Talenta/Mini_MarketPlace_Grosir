@props(['variant' => 'dark'])

@auth
    @php
        $user = auth()->user();
        $roleLabel = match (true) {
            $user->isAdmin() => 'Admin Hub',
            $user->isTenantOperator() => 'Mitra Toko',
            default => 'Pembeli',
        };

        $triggerClasses = $variant === 'light'
            ? 'inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full border border-slate-200 bg-white py-1 pe-3 ps-1.5 text-xs font-bold text-slate-800 shadow-2xs transition-colors hover:border-slate-300 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700'
            : 'inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-full border border-slate-700/80 bg-slate-800/80 py-1 pe-3 ps-1.5 text-xs font-bold text-slate-100 transition-colors hover:border-amber-500/60 hover:bg-slate-800';
    @endphp

    <div
        x-data="{ open: false, confirmLogout: false }"
        @keydown.escape.window="open = false; confirmLogout = false"
        class="relative"
    >
        <button
            type="button"
            @click="open = !open"
            :aria-expanded="open"
            data-test="account-menu-button"
            class="{{ $triggerClasses }}"
        >
            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-amber-500 text-[10px] font-extrabold text-slate-950">
                {{ $user->initials() }}
            </span>
            <span class="hidden max-w-28 truncate sm:inline">{{ $user->name }}</span>
            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
            </svg>
        </button>

        <!-- Dropdown Menu Akun -->
        <div
            x-cloak
            x-show="open"
            x-transition.opacity.duration.150ms
            @click.outside="open = false"
            class="absolute end-0 z-30 mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-800 shadow-xl ring-1 ring-slate-900/5 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
        >
            <div class="border-b border-slate-100 bg-slate-50/80 px-3.5 py-3 dark:border-slate-800 dark:bg-slate-950/60">
                <div class="flex items-center justify-between gap-2">
                    <span class="truncate text-xs font-extrabold text-slate-900 dark:text-slate-100">{{ $user->name }}</span>
                    <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800 dark:bg-amber-950/70 dark:text-amber-300">
                        {{ $roleLabel }}
                    </span>
                </div>
                <div class="mt-0.5 truncate font-mono text-[10.5px] text-slate-500 dark:text-slate-400">
                    {{ $user->email }}
                </div>
            </div>

            <div class="flex flex-col gap-0.5 p-1.5 text-xs font-semibold">
                <a
                    href="{{ route('dashboard') }}"
                    wire:navigate
                    @click="open = false"
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-2 text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-950 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="9" /><rect x="14" y="3" width="7" height="5" /><rect x="14" y="12" width="7" height="9" /><rect x="3" y="16" width="7" height="5" /></svg>
                    <span>Dasbor Akun</span>
                </a>
                <a
                    href="{{ route('profile.edit') }}"
                    wire:navigate
                    @click="open = false"
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-2 text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-950 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></svg>
                    <span>Profil Saya</span>
                </a>
                <a
                    href="{{ route('security.edit') }}"
                    wire:navigate
                    @click="open = false"
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-2 text-slate-700 transition-colors hover:bg-slate-100 hover:text-slate-950 dark:text-slate-200 dark:hover:bg-slate-800"
                >
                    <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" /></svg>
                    <span>Keamanan Akun</span>
                </a>
            </div>

            <div class="border-t border-slate-100 p-1.5 dark:border-slate-800">
                <button
                    type="button"
                    @click="open = false; confirmLogout = true"
                    data-test="open-logout-modal-button"
                    class="flex w-full cursor-pointer items-center justify-between rounded-md bg-rose-50 px-2.5 py-2 text-left text-xs font-bold text-rose-600 transition-colors hover:bg-rose-100 dark:bg-rose-950/60 dark:text-rose-400 dark:hover:bg-rose-950"
                >
                    <span>Keluar</span>
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" y1="12" x2="9" y2="12" /></svg>
                </button>
            </div>
        </div>

        <!-- Modal Konfirmasi Logout (SCREEN-AUTH-03) -->
        <x-logout-confirmation-modal title-id="account-logout-modal-title" />
    </div>
@else
    <div class="flex items-center gap-2">
        <a
            href="{{ route('login') }}"
            wire:navigate
            class="{{ $variant === 'light'
                ? 'inline-flex min-h-9 items-center rounded-md border border-slate-300 px-3 text-xs font-bold text-slate-700 transition-colors hover:bg-slate-100 dark:border-slate-700 dark:text-slate-200'
                : 'inline-flex min-h-9 items-center rounded-md border border-slate-700 px-3 text-xs font-bold text-slate-200 transition-colors hover:border-amber-500/70 hover:text-amber-400' }}"
        >
            Masuk
        </a>
        @if (Route::has('register'))
            <a
                href="{{ route('register') }}"
                wire:navigate
                class="inline-flex min-h-9 items-center rounded-md bg-amber-500 px-3 text-xs font-bold text-slate-950 transition-colors hover:bg-amber-600 hover:text-white"
            >
                Daftar
            </a>
        @endif
    </div>
@endauth
