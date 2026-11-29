@props(['titleId' => 'logout-modal-title'])

<template x-teleport="body">
    <div
        x-cloak
        x-show="confirmLogout"
        x-transition.opacity.duration.150ms
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $titleId }}"
    >
        <div
            @click.outside="confirmLogout = false"
            class="w-full max-w-sm rounded-xl border border-slate-200 border-t-4 border-t-amber-500 bg-white p-6 shadow-2xl dark:border-slate-700 dark:border-t-amber-500 dark:bg-slate-900"
        >
            <div class="mb-3 flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                    <polyline points="16 17 21 12 16 7" />
                    <line x1="21" y1="12" x2="9" y2="12" />
                </svg>
            </div>

            <h3 id="{{ $titleId }}" class="text-base font-extrabold text-slate-950 dark:text-slate-100">
                Keluar dari akun?
            </h3>
            <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                Sesi Anda akan diakhiri di perangkat ini. Isi keranjang tetap tersimpan di akun dan dapat dilanjutkan setelah login kembali.
            </p>

            <div class="mt-5 flex items-center gap-2.5">
                <x-button
                    type="button"
                    variant="outline"
                    class="flex-1"
                    @click="confirmLogout = false"
                >
                    Batal
                </x-button>

                <form method="POST" action="{{ route('logout') }}" class="flex-1">
                    @csrf
                    <x-button
                        type="submit"
                        variant="slate"
                        class="w-full"
                        data-test="logout-button"
                    >
                        Ya, Keluar
                    </x-button>
                </form>
            </div>
        </div>
    </div>
</template>
