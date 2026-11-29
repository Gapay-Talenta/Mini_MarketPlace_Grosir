<x-layouts::auth title="Masuk ke Akun">
    <x-slot:aside>
        <div class="my-auto space-y-3">
            <h2 class="text-2xl font-extrabold leading-snug tracking-tight text-white">
                Belanja grosir lintas toko dalam satu keranjang.
            </h2>
            <p class="text-xs leading-relaxed text-slate-300">
                Harga tier otomatis, ongkir per toko berdasarkan berat, dan pelacakan kiriman dari satu akun.
            </p>
        </div>

        <div class="flex flex-col gap-2.5 text-xs text-slate-300">
            <div class="flex items-center gap-2.5">
                <span class="text-amber-400" aria-hidden="true">&#10003;</span>
                <span>Potongan hingga 4 tier grosir otomatis</span>
            </div>
            <div class="flex items-center gap-2.5">
                <span class="text-amber-400" aria-hidden="true">&#10003;</span>
                <span>Pembayaran QRIS Dinamis satu tagihan</span>
            </div>
            <div class="flex items-center gap-2.5">
                <span class="text-amber-400" aria-hidden="true">&#10003;</span>
                <span>Notifikasi status real-time via WhatsApp</span>
            </div>
        </div>
    </x-slot:aside>

    <div class="flex flex-col gap-5">
        <x-auth-session-status :status="session('status')" />

        <x-auth-header
            title="Masuk ke Akun"
            description="Gunakan email dan kata sandi akun pembeli, toko grosir, atau admin hub Anda."
        />

        @if ($errors->any())
            <div class="flex items-center gap-2 rounded-md border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700 dark:border-rose-800/70 dark:bg-rose-950/60 dark:text-rose-300" role="alert">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="12" /><line x1="12" y1="16" x2="12.01" y2="16" />
                </svg>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
            @csrf

            <div class="flex flex-col gap-1.5">
                <label for="email" class="text-xs font-bold text-slate-700 dark:text-slate-200">
                    Email
                </label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                    placeholder="nama@grosir.test"
                    class="min-h-11 w-full rounded-md border border-slate-300 bg-white px-3.5 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition-colors focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder-slate-500"
                />
            </div>

            <div class="flex flex-col gap-1.5" x-data="{ show: false }">
                <div class="flex items-center justify-between gap-2">
                    <label for="password" class="text-xs font-bold text-slate-700 dark:text-slate-200">
                        Kata sandi
                    </label>

                    @if (Route::has('password.request'))
                        <a
                            href="{{ route('password.request') }}"
                            wire:navigate
                            class="text-xs font-semibold text-amber-600 hover:text-amber-700 hover:underline dark:text-amber-400"
                        >
                            Lupa kata sandi?
                        </a>
                    @endif
                </div>

                <div class="relative">
                    <input
                        id="password"
                        name="password"
                        :type="show ? 'text' : 'password'"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan kata sandi"
                        class="min-h-11 w-full rounded-md border border-slate-300 bg-white pe-14 ps-3.5 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition-colors focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder-slate-500"
                    />
                    <button
                        type="button"
                        @click="show = !show"
                        class="absolute inset-y-0 end-0 flex cursor-pointer items-center px-3 text-xs font-semibold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200"
                        :aria-label="show ? 'Sembunyikan kata sandi' : 'Lihat kata sandi'"
                    >
                        <span x-text="show ? 'Tutup' : 'Lihat'">Lihat</span>
                    </button>
                </div>
            </div>

            <label class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    @checked(old('remember'))
                    class="h-4 w-4 rounded-sm border-slate-300 text-amber-500 accent-amber-500 focus:ring-amber-500 dark:border-slate-600"
                />
                <span>Ingat saya di perangkat ini</span>
            </label>

            <!-- Kebijakan UC-19 ditampilkan agar pengguna tahu konsekuensi percobaan gagal. -->
            <p class="rounded-md border border-slate-200 border-l-3 border-l-amber-500 bg-slate-50 px-3 py-2 text-[11px] leading-relaxed text-slate-600 dark:border-slate-800 dark:border-l-amber-500 dark:bg-slate-800/60 dark:text-slate-400" data-test="lockout-policy">
                5× gagal dalam 10 menit → akun terkunci 15 menit. Sesi berakhir setelah 8 jam tidak aktif.
            </p>

            <x-button variant="primary" type="submit" class="mt-1 w-full" data-test="login-button">
                Masuk
            </x-button>
        </form>

        @if (Route::has('register'))
            <div class="border-t border-slate-100 pt-4 text-center text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
                <span>Belum punya akun pembeli?</span>
                <a
                    href="{{ route('register') }}"
                    wire:navigate
                    class="ms-1 font-bold text-amber-600 hover:text-amber-700 hover:underline dark:text-amber-400"
                >
                    Daftar sebagai pembeli
                </a>
            </div>
        @endif
    </div>
</x-layouts::auth>
