<x-layouts::auth title="Ajukan Mitra Toko Grosir">
    <x-slot:aside>
        <div class="my-auto space-y-3">
            <h2 class="text-2xl font-extrabold leading-snug tracking-tight text-white">
                Buka toko grosir Anda dan jangkau ribuan warung.
            </h2>
            <p class="text-xs leading-relaxed text-slate-300">
                Ajukan kemitraan toko secara mandiri. Setelah diverifikasi oleh Admin Hub, akun owner Anda akan diaktifkan dan tautan atur kata sandi dikirim ke surel terdaftar.
            </p>
        </div>

        <div class="rounded-xl border border-slate-800 bg-slate-900/80 p-4 text-xs text-slate-300">
            <div class="mb-2 font-bold text-amber-400">Alur Persetujuan Mitra</div>
            <div class="flex flex-col gap-1.5">
                <div class="flex items-center gap-2"><span class="font-mono text-amber-400">01</span><span>Isi identitas toko, PIC, &amp; rekening pencairan</span></div>
                <div class="flex items-center gap-2"><span class="font-mono text-amber-400">02</span><span>Admin Hub meninjau &amp; menetapkan tarif komisi</span></div>
                <div class="flex items-center gap-2"><span class="font-mono text-amber-400">03</span><span>Terima tautan kata sandi &amp; mulai kelola katalog</span></div>
            </div>
        </div>
    </x-slot:aside>

    <div class="flex flex-col gap-4">
        <!-- Tab Switcher: Pembeli | Mitra Toko (Owner) -->
        <div class="grid grid-cols-2 gap-1 rounded-lg bg-slate-100 p-1 text-xs font-bold dark:bg-slate-800" role="tablist" aria-label="Pilih Jenis Pendaftaran">
            <a
                href="{{ route('register') }}"
                wire:navigate
                class="flex items-center justify-center rounded-md px-3 py-2 text-slate-600 transition-colors hover:text-slate-950 dark:text-slate-400 dark:hover:text-white"
            >
                Pembeli
            </a>
            <span
                aria-current="page"
                class="flex items-center justify-center rounded-md bg-white px-3 py-2 text-slate-950 shadow-2xs dark:bg-slate-900 dark:text-amber-400"
            >
                Mitra Toko (Owner)
            </span>
        </div>

        @if (session('application_submitted'))
            @php($submitted = session('application_submitted'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-5 text-emerald-900 dark:border-emerald-800/70 dark:bg-emerald-950/60 dark:text-emerald-200" role="status" data-test="application-submitted-banner">
                <div class="flex items-center gap-2.5 text-sm font-extrabold">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs text-white">&#10003;</span>
                    <span>Pengajuan Mitra Toko Terkirim</span>
                </div>
                <p class="mt-2 text-xs leading-relaxed">
                    Pengajuan untuk <strong>{{ $submitted['store_name'] }}</strong> sedang menunggu persetujuan Admin Hub. Setelah disetujui, tautan atur kata sandi akan dikirim ke <span class="font-mono font-bold">{{ $submitted['pic_email'] }}</span>.
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('home') }}" wire:navigate>
                        <x-button variant="secondary" class="min-h-9 px-3 text-xs">Kembali ke Beranda</x-button>
                    </a>
                    <a href="{{ route('login') }}" wire:navigate>
                        <x-button variant="primary" class="min-h-9 px-3 text-xs">Ke Halaman Masuk</x-button>
                    </a>
                </div>
            </div>
        @else
            <x-auth-header
                title="Ajukan Mitra Toko Grosir"
                description="Lengkapi data toko dan rekening pencairan. Pengajuan akan diverifikasi oleh Admin Hub sebelum aktif."
            />

            @if ($errors->any())
                <div class="flex items-start gap-2 rounded-md border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700 dark:border-rose-800/70 dark:bg-rose-950/60 dark:text-rose-300" role="alert">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" /><line x1="12" y1="8" x2="12" y2="12" /><line x1="12" y1="16" x2="12.01" y2="16" />
                    </svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form
                method="POST"
                action="{{ route('store-applications.store') }}"
                class="flex flex-col gap-3.5"
                x-data="{
                    storeName: @js(old('store_name', '')),
                    storeSlug: @js(old('store_slug', '')),
                    slugTouched: @js(filled(old('store_slug'))),
                    slugify(val) {
                        return val.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
                    }
                }"
            >
                @csrf

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label for="store_name" class="text-xs font-bold text-slate-700 dark:text-slate-200">Nama Toko Grosir</label>
                        <input
                            id="store_name"
                            name="store_name"
                            type="text"
                            x-model="storeName"
                            @input="if (!slugTouched) storeSlug = slugify(storeName)"
                            required
                            autofocus
                            placeholder="Contoh: Grosir Makmur Jaya"
                            class="min-h-10.5 w-full rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                        @error('store_name')
                            <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="store_slug" class="text-xs font-bold text-slate-700 dark:text-slate-200">Slug URL Toko</label>
                        <input
                            id="store_slug"
                            name="store_slug"
                            type="text"
                            x-model="storeSlug"
                            @input="slugTouched = true"
                            required
                            placeholder="grosir-makmur-jaya"
                            class="min-h-10.5 w-full rounded-md border border-slate-300 bg-white px-3 font-mono text-xs text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                        @error('store_slug')
                            <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="description" class="text-xs font-bold text-slate-700 dark:text-slate-200">Deskripsi Singkat &amp; Lokasi Gudang</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="2"
                        placeholder="Contoh: Distributor sembako & kebutuhan warung area Surabaya Timur"
                        class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    >{{ old('description') }}</textarea>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1">
                        <label for="pic_name" class="text-xs font-bold text-slate-700 dark:text-slate-200">Nama Pemilik (Owner)</label>
                        <input
                            id="pic_name"
                            name="pic_name"
                            type="text"
                            value="{{ old('pic_name') }}"
                            required
                            placeholder="Nama lengkap pemilik"
                            class="min-h-10.5 w-full rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                        @error('pic_name')
                            <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="flex flex-col gap-1">
                        <label for="pic_phone" class="text-xs font-bold text-slate-700 dark:text-slate-200">Nomor WhatsApp Aktif</label>
                        <input
                            id="pic_phone"
                            name="pic_phone"
                            type="tel"
                            inputmode="tel"
                            value="{{ old('pic_phone') }}"
                            required
                            placeholder="081234567890"
                            class="min-h-10.5 w-full rounded-md border border-slate-300 bg-white px-3 font-mono text-sm text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                        />
                        @error('pic_phone')
                            <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</span>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <label for="pic_email" class="text-xs font-bold text-slate-700 dark:text-slate-200">Surel Pemilik (Untuk Aktivasi Akun)</label>
                    <input
                        id="pic_email"
                        name="pic_email"
                        type="email"
                        value="{{ old('pic_email') }}"
                        required
                        placeholder="owner@tokogrosir.id"
                        class="min-h-10.5 w-full rounded-md border border-slate-300 bg-white px-3 text-sm text-slate-900 placeholder-slate-400 shadow-2xs focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                    @error('pic_email')
                        <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</span>
                    @enderror
                </div>

                <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-950/50">
                    <div class="mb-2.5 text-[11px] font-extrabold text-slate-700 dark:text-slate-300">Rekening Pencairan Dana (Disimpan Terenkripsi)</div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div>
                            <label for="bank_name" class="text-[11px] font-bold text-slate-600 dark:text-slate-300">Nama Bank</label>
                            <input
                                id="bank_name"
                                name="bank_name"
                                type="text"
                                value="{{ old('bank_name') }}"
                                required
                                placeholder="BCA / BRI / Mandiri"
                                class="mt-1 min-h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                            />
                        </div>
                        <div>
                            <label for="account_holder_name" class="text-[11px] font-bold text-slate-600 dark:text-slate-300">Nama Pemilik Rekening</label>
                            <input
                                id="account_holder_name"
                                name="account_holder_name"
                                type="text"
                                value="{{ old('account_holder_name') }}"
                                required
                                placeholder="Sesuai buku tabungan"
                                class="mt-1 min-h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-xs text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label for="account_number" class="text-[11px] font-bold text-slate-600 dark:text-slate-300">Nomor Rekening</label>
                            <input
                                id="account_number"
                                name="account_number"
                                type="text"
                                inputmode="numeric"
                                required
                                placeholder="6 - 20 digit angka"
                                class="mt-1 min-h-10 w-full rounded-md border border-slate-300 bg-white px-3 font-mono text-xs text-slate-900 focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                            />
                        </div>
                    </div>
                </div>

                <label class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                    <input
                        type="checkbox"
                        name="terms"
                        value="1"
                        @checked(old('terms'))
                        required
                        class="h-4 w-4 rounded-sm border-slate-300 text-amber-500 accent-amber-500 focus:ring-amber-500"
                    />
                    <span>Saya menyetujui verifikasi kemitraan &amp; ketentuan komisi platform</span>
                </label>

                <x-button variant="primary" type="submit" class="mt-1 w-full" data-test="submit-store-application-button">
                    Kirim Pengajuan Mitra Toko
                </x-button>
            </form>
        @endif

        <div class="border-t border-slate-100 pt-3.5 text-center text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
            <span>Sudah memiliki akun?</span>
            <a href="{{ route('login') }}" wire:navigate class="ms-1 font-bold text-amber-600 hover:text-amber-700 hover:underline dark:text-amber-400">
                Masuk di sini
            </a>
        </div>
    </div>
</x-layouts::auth>
