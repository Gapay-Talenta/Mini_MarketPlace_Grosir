<x-layouts.admin title="Daftarkan Toko Grosir">
    <div class="mb-6">
        <a href="{{ route('admin.stores.index') }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-semibold text-slate-500 transition-colors hover:text-slate-900 dark:hover:text-slate-200">
            &larr; Kembali ke Daftar Toko
        </a>
        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">Daftarkan Toko Grosir Baru</h1>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Lengkapi identitas toko, akun penanggung jawab (owner), dan rekening bank pencairan.</p>
    </div>

    @if ($errors->any())
        <div class="mb-6 rounded-lg border border-rose-200 bg-rose-50 p-4 text-xs font-medium text-rose-800 dark:border-rose-800/70 dark:bg-rose-950/60 dark:text-rose-300" role="alert">
            <div class="mb-1.5 font-bold">Periksa kembali isian formulir:</div>
            <ul class="list-disc space-y-1 ps-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.stores.store') }}" class="grid max-w-4xl grid-cols-1 gap-6 md:grid-cols-2">
        @csrf

        <!-- Kolom Kiri: Identitas Toko & Tarif -->
        <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-100 pb-3 dark:border-slate-800">
                <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">Identitas Toko &amp; Tarif</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Informasi publik toko, komisi awal, dan tarif ongkir per kg.</p>
            </div>

            <x-input name="name" label="Nama Toko Grosir" placeholder="Contoh: Sembako Berkah Grosir" value="{{ old('name') }}" required />
            <x-input name="slug" label="Slug URL" placeholder="contoh: sembako-berkah" value="{{ old('slug') }}" class="font-mono" required />

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-input name="commission_rate" label="Komisi Awal (%)" type="number" step="0.01" min="0" max="100" value="{{ old('commission_rate', '10.00') }}" class="font-mono tabular-nums" required />
                <x-input name="rate_per_kg" label="Ongkir / kg (Rp)" type="number" min="0" step="500" value="{{ old('rate_per_kg', '8000') }}" class="font-mono tabular-nums" required />
            </div>

            <div class="flex flex-col gap-1.5">
                <label for="description" class="text-xs font-bold text-slate-700 dark:text-slate-200">Deskripsi Toko</label>
                <textarea
                    id="description"
                    name="description"
                    rows="3"
                    class="w-full rounded-md border border-slate-300 bg-white p-3 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition-colors focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    placeholder="Keterangan singkat komoditas atau lokasi gudang..."
                >{{ old('description') }}</textarea>
            </div>
        </div>

        <!-- Kolom Kanan: Penanggung Jawab & Rekening Bank -->
        <div class="space-y-6">
            <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-100 pb-3 dark:border-slate-800">
                    <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">Penanggung Jawab (Owner)</h2>
                    <p class="mt-0.5 text-[11px] text-slate-500">Tautan atur kata sandi awal akan dikirim ke surel berikut.</p>
                </div>

                <x-input name="pic_name" label="Nama Penanggung Jawab" placeholder="Nama lengkap owner toko" value="{{ old('pic_name') }}" required />
                <x-input name="pic_email" label="Surel (Menerima Tautan Atur Kata Sandi)" type="email" placeholder="owner@tokogrosir.test" value="{{ old('pic_email') }}" required />
            </div>

            <div class="space-y-4 rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="border-b border-slate-100 pb-3 dark:border-slate-800">
                    <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">Rekening Bank Pencairan</h2>
                    <p class="mt-0.5 text-[11px] text-slate-500">Nomor rekening disimpan terenkripsi di basis data.</p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-input name="bank_name" label="Nama Bank" placeholder="BCA / BRI / Mandiri" value="{{ old('bank_name') }}" required />
                    <x-input name="account_holder_name" label="Nama Pemilik Rekening" value="{{ old('account_holder_name') }}" required />
                </div>
                <x-input name="account_number" label="Nomor Rekening" inputmode="numeric" placeholder="6 - 20 digit angka" class="font-mono" required />
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 md:col-span-2">
            <a href="{{ route('admin.stores.index') }}" wire:navigate>
                <x-button variant="secondary">Batal</x-button>
            </a>
            <x-button type="submit" variant="primary">Simpan &amp; Kirim Kredensial Awal</x-button>
        </div>
    </form>
</x-layouts.admin>
