<x-layouts.admin title="Toko Grosir &amp; Skema Komisi">
    @if (session('status'))
        <div class="mb-5 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/60 dark:text-emerald-300" role="status">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">Toko Grosir &amp; Skema Komisi</h1>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Kelola mitra toko grosir, penanggung jawab, tarif komisi platform, dan status operasional.</p>
        </div>
        <a href="{{ route('admin.stores.create') }}" wire:navigate>
            <x-button variant="primary">+ Daftarkan Toko</x-button>
        </a>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[46rem] text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold tracking-wide text-slate-600 dark:border-slate-800 dark:bg-slate-800/60 dark:text-slate-300">
                    <tr>
                        <th class="px-5 py-3.5">Toko Grosir</th>
                        <th class="px-5 py-3.5">Penanggung Jawab &amp; Rekening</th>
                        <th class="px-5 py-3.5">Komisi Aktif</th>
                        <th class="px-5 py-3.5">Ongkir / kg</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                    @forelse ($stores as $store)
                        @php
                            $owner = $store->admins->first()?->user;
                            $bank = $store->bankAccounts->first();
                            $activeComm = $store->commissionRates->first();
                        @endphp
                        <tr @class([
                            'transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/40',
                            'opacity-65' => $store->status !== 'aktif',
                        ])>
                            <td class="px-5 py-4">
                                <div class="font-bold text-slate-950 dark:text-slate-100">{{ $store->name }}</div>
                                <div class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ $store->slug }}</div>
                            </td>
                            <td class="px-5 py-4 text-xs text-slate-700 dark:text-slate-300">
                                <div class="font-semibold">{{ $owner?->name ?? '—' }}</div>
                                @if ($bank)
                                    <div class="mt-0.5 font-mono text-[11px] text-slate-500">{{ $bank->bank_name }} &bull;&bull;{{ $bank->account_last4 }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-4 font-mono text-xs font-extrabold tabular-nums text-amber-700 dark:text-amber-400">
                                {{ $activeComm ? rtrim(rtrim(number_format((float) $activeComm->rate_percent, 2, ',', '.'), '0'), ',') . '%' : '—' }}
                            </td>
                            <td class="px-5 py-4 text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-300">
                                Rp {{ number_format($store->shippingRate?->rate_per_kg ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="px-5 py-4">
                                <x-status-badge :status="$store->status === 'aktif' ? 'active' : 'suspended'">
                                    {{ strtoupper($store->status) }}
                                </x-status-badge>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a
                                        href="{{ route('admin.stores.edit', $store) }}"
                                        wire:navigate
                                        class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 shadow-2xs transition-colors hover:border-amber-400 hover:bg-amber-50 hover:text-amber-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                    >
                                        Kelola
                                    </a>

                                    <form
                                        method="POST"
                                        action="{{ route('admin.stores.status', $store) }}"
                                        data-confirm="{{ $store->status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }} {{ $store->name }}?"
                                        onsubmit="return confirm(this.dataset.confirm)"
                                    >
                                        @csrf
                                        <input type="hidden" name="status" value="{{ $store->status === 'aktif' ? 'nonaktif' : 'aktif' }}">
                                        <button
                                            type="submit"
                                            class="cursor-pointer rounded-md px-2 py-1 text-xs font-bold transition-colors {{ $store->status === 'aktif' ? 'text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:text-rose-400 dark:hover:bg-rose-950/60' : 'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700 dark:text-emerald-400 dark:hover:bg-emerald-950/60' }}"
                                        >
                                            {{ $store->status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6">
                                <x-empty-state
                                    title="Belum ada toko grosir"
                                    description="Klik tombol di atas untuk mendaftarkan mitra toko grosir pertama."
                                >
                                    <x-slot:action>
                                        <a href="{{ route('admin.stores.create') }}" wire:navigate>
                                            <x-button variant="primary">+ Daftarkan Toko</x-button>
                                        </a>
                                    </x-slot:action>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">Toko nonaktif otomatis disembunyikan dari katalog publik tanpa menghapus data historis.</p>
</x-layouts.admin>
