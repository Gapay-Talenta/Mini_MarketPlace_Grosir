<x-layouts.admin title="Dashboard Platform">
    <div class="space-y-6">
        <!-- Header Card -->
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div>
                <h1 class="text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">Pusat Kendali Platform Grosir</h1>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    Tata kelola kemitraan toko, tarif komisi platform bertingkat, dan ringkasan transaksi marketplace.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('admin.store-applications.index') }}" wire:navigate>
                    <x-button variant="secondary">
                        <span>Pengajuan Toko</span>
                        @if (($pendingApplications ?? 0) > 0)
                            <span class="rounded-full bg-amber-500 px-1.5 py-0.5 font-mono text-[10px] font-extrabold text-slate-950">{{ $pendingApplications }}</span>
                        @endif
                    </x-button>
                </a>
                <a href="{{ route('admin.stores.index') }}" wire:navigate>
                    <x-button variant="secondary">Kelola Semua Toko</x-button>
                </a>
                <a href="{{ route('admin.stores.create') }}" wire:navigate>
                    <x-button variant="primary">+ Daftarkan Toko</x-button>
                </a>
            </div>
        </div>

        <!-- KPI Summary -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Total Mitra Toko</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" /><polyline points="9 22 9 12 15 12 15 22" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-950 dark:text-slate-100">{{ $totalStores }}</div>
                <div class="mt-1 text-[11px] text-slate-400">Terdaftar pada platform</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Mitra Aktif</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 6 9 17 4 12" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-emerald-600 dark:text-emerald-400">{{ $activeStores }}</div>
                <div class="mt-1 text-[11px] text-slate-400">Tampil di katalog publik</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Mitra Nonaktif</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-600 dark:bg-rose-950/60 dark:text-rose-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10" /><line x1="4.93" y1="4.93" x2="19.07" y2="19.07" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-rose-600 dark:text-rose-400">{{ $inactiveStores }}</div>
                <div class="mt-1 text-[11px] text-slate-400">Disembunyikan sementara</div>
            </div>
        </div>

        <!-- Ringkasan Penjualan Platform & Ekspor CSV -->
        @php
            $adminCsvUrl = route('admin.reports.csv', array_filter([
                'from' => $fromInput !== '' ? $fromInput : null,
                'to' => $toInput !== '' ? $toInput : null,
                'store_id' => $selectedStoreId,
            ]));
        @endphp
        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">Ringkasan Penjualan &amp; Komisi Platform</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Dihitung langsung dari snapshot sub-order berbayar (paid/processing/shipped/completed).</p>
                </div>
                <a
                    href="{{ $adminCsvUrl }}"
                    data-test="admin-export-csv"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-md bg-slate-900 px-3.5 text-xs font-bold text-white transition hover:bg-slate-800 dark:bg-amber-500 dark:text-slate-950 dark:hover:bg-amber-400"
                >
                    <span>&darr; Ekspor CSV Platform</span>
                </a>
            </div>

            <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="admin-from" class="mb-1 block text-[11px] font-bold text-slate-600 dark:text-slate-400">Dari Tanggal</label>
                    <input
                        id="admin-from"
                        type="date"
                        name="from"
                        value="{{ $fromInput }}"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>
                <div>
                    <label for="admin-to" class="mb-1 block text-[11px] font-bold text-slate-600 dark:text-slate-400">Sampai Tanggal</label>
                    <input
                        id="admin-to"
                        type="date"
                        name="to"
                        value="{{ $toInput }}"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>
                <div>
                    <label for="admin-store" class="mb-1 block text-[11px] font-bold text-slate-600 dark:text-slate-400">Filter Toko</label>
                    <select
                        id="admin-store"
                        name="store_id"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    >
                        <option value="">Semua Mitra Toko</option>
                        @foreach ($stores as $filterStore)
                            <option value="{{ $filterStore->id }}" @selected($selectedStoreId === $filterStore->id)>
                                {{ $filterStore->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit" variant="secondary">Terapkan</x-button>
                @if ($fromInput !== '' || $toInput !== '' || $selectedStoreId !== null)
                    <a href="{{ route('admin.dashboard') }}" wire:navigate class="py-2 text-xs font-bold text-slate-500 hover:underline">
                        Reset
                    </a>
                @endif
            </form>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/50">
                    <p class="text-[11px] font-semibold text-slate-500">Sub-Order Berbayar</p>
                    <p class="mt-1 font-mono text-xl font-black text-slate-950 dark:text-white">{{ $salesSummary->totalSubOrders }}</p>
                </div>
                <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-950/50">
                    <p class="text-[11px] font-semibold text-slate-500">Omzet Kotor (GMV)</p>
                    <p class="mt-1 font-mono text-xl font-black text-slate-950 dark:text-white">Rp {{ number_format($salesSummary->grossRevenue, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-lg border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-900/50 dark:bg-amber-950/30">
                    <p class="text-[11px] font-semibold text-amber-800 dark:text-amber-300">Komisi Platform</p>
                    <p class="mt-1 font-mono text-xl font-black text-amber-700 dark:text-amber-400">Rp {{ number_format($salesSummary->commissionTotal, 0, ',', '.') }}</p>
                </div>
                <div class="rounded-lg border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900/50 dark:bg-emerald-950/30">
                    <p class="text-[11px] font-semibold text-emerald-800 dark:text-emerald-300">Omzet Bersih Mitra</p>
                    <p class="mt-1 font-mono text-xl font-black text-emerald-700 dark:text-emerald-400">Rp {{ number_format($salesSummary->netRevenue, 0, ',', '.') }}</p>
                </div>
            </div>
        </section>

        <!-- Stores Table Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">
                        Daftar Mitra Toko Grosir
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Ringkasan komisi aktif dan ongkos kirim per kilogram.</p>
                </div>
                <span class="rounded-full bg-slate-100 px-2.5 py-1 font-mono text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    Effective-Dated Interval
                </span>
            </div>

            <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                <table class="w-full min-w-[44rem] text-left text-sm">
                    <thead class="bg-slate-950 text-[11px] font-bold tracking-wide text-slate-200">
                        <tr>
                            <th class="px-4 py-3">Nama Toko Grosir</th>
                            <th class="px-4 py-3">Penanggung Jawab / Kontak</th>
                            <th class="px-4 py-3">Tarif Komisi</th>
                            <th class="px-4 py-3">Ongkir / kg</th>
                            <th class="px-4 py-3">Status Mitra</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900">
                        @forelse ($stores as $store)
                            @php
                                $owner = $store->admins->first()?->user;
                                $activeComm = $store->commissionRates->first();
                            @endphp
                            <tr class="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                <td class="px-4 py-3.5">
                                    <div class="font-bold text-slate-950 dark:text-slate-100">{{ $store->name }}</div>
                                    <div class="font-mono text-xs text-slate-500 dark:text-slate-400">{{ $store->slug }}</div>
                                </td>
                                <td class="px-4 py-3.5 text-xs text-slate-700 dark:text-slate-300">
                                    <div class="font-semibold">{{ $owner?->name ?? '—' }}</div>
                                    @if ($owner?->email)
                                        <div class="font-mono text-[11px] text-slate-500">{{ $owner->email }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 font-mono text-xs font-extrabold tabular-nums text-amber-700 dark:text-amber-400">
                                    {{ $activeComm ? rtrim(rtrim(number_format((float) $activeComm->rate_percent, 2, ',', '.'), '0'), ',') . '%' : '—' }}
                                </td>
                                <td class="px-4 py-3.5 text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-300">
                                    Rp {{ number_format($store->shippingRate?->rate_per_kg ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5">
                                    <x-status-badge :status="$store->status === 'aktif' ? 'active' : 'suspended'">
                                        {{ strtoupper($store->status) }}
                                    </x-status-badge>
                                </td>
                                <td class="px-4 py-3.5 text-right">
                                    <a
                                        href="{{ route('admin.stores.edit', $store) }}"
                                        wire:navigate
                                        class="inline-flex items-center rounded-md border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 shadow-2xs transition-colors hover:border-amber-400 hover:bg-amber-50 hover:text-amber-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:border-amber-500/60 dark:hover:text-amber-300"
                                    >
                                        Kelola
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="px-4 py-6" colspan="6">
                                    <x-empty-state
                                        title="Belum Ada Toko Terdaftar"
                                        description="Daftarkan mitra toko grosir pertama untuk mulai mengatur tarif komisi, rekening pencairan, dan operator toko."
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
    </div>
</x-layouts.admin>
