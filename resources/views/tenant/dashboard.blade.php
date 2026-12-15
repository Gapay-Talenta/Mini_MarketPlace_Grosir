@php
    $subOrderStatusMap = [
        'paid' => ['badge' => 'pending', 'label' => 'Perlu Diproses'],
        'processing' => ['badge' => 'sky', 'label' => 'Diproses'],
        'shipped' => ['badge' => 'sky', 'label' => 'Dikirim'],
        'completed' => ['badge' => 'active', 'label' => 'Selesai'],
    ];
    $csvUrl = route('tenant.reports.csv', array_filter([
        'tenant' => $tenant,
        'from' => $fromInput !== '' ? $fromInput : null,
        'to' => $toInput !== '' ? $toInput : null,
    ]));
@endphp

<x-layouts.tenant title="Dashboard Toko Grosir" :tenant="$tenant">
    <div class="space-y-6">
        <!-- Store Header -->
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">{{ $tenant->name }}</h1>
                    <x-status-badge :status="$tenant->status === 'aktif' ? 'active' : 'suspended'">
                        {{ $tenant->status === 'aktif' ? 'Mitra Aktif' : 'Mitra Nonaktif' }}
                    </x-status-badge>
                </div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Slug Toko: <span class="font-mono font-semibold text-amber-700 dark:text-amber-400">{{ $tenant->slug }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('tenant.orders.index', ['tenant' => $tenant]) }}" wire:navigate>
                    <x-button variant="secondary">
                        Pesanan &amp; Kirim
                        @if ($summary->readyToShipCount > 0)
                            <span class="rounded-full bg-amber-500 px-1.5 py-0.5 font-mono text-[10px] font-extrabold text-slate-950">{{ $summary->readyToShipCount }}</span>
                        @endif
                    </x-button>
                </a>
                <a href="{{ route('tenant.products.manager', ['tenant' => $tenant]) }}" wire:navigate>
                    <x-button variant="primary">+ Kelola Produk</x-button>
                </a>
            </div>
        </div>

        <!-- Filter Rentang Tanggal & Ekspor CSV -->
        <form method="GET" action="{{ route('tenant.dashboard', ['tenant' => $tenant]) }}" class="flex flex-wrap items-end justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="tenant-from" class="mb-1 block text-[11px] font-bold text-slate-600 dark:text-slate-400">Dari Tanggal</label>
                    <input
                        id="tenant-from"
                        type="date"
                        name="from"
                        value="{{ $fromInput }}"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>
                <div>
                    <label for="tenant-to" class="mb-1 block text-[11px] font-bold text-slate-600 dark:text-slate-400">Sampai Tanggal</label>
                    <input
                        id="tenant-to"
                        type="date"
                        name="to"
                        value="{{ $toInput }}"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                    />
                </div>
                <x-button type="submit" variant="secondary">Terapkan Filter</x-button>
                @if ($fromInput !== '' || $toInput !== '')
                    <a href="{{ route('tenant.dashboard', ['tenant' => $tenant]) }}" wire:navigate class="py-2 text-xs font-bold text-slate-500 hover:underline">
                        Reset
                    </a>
                @endif
            </div>

            <a
                href="{{ $csvUrl }}"
                data-test="tenant-export-csv"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-md bg-slate-900 px-3.5 text-xs font-bold text-white transition hover:bg-slate-800 dark:bg-amber-500 dark:text-slate-950 dark:hover:bg-amber-400"
            >
                <span>&darr; Ekspor CSV Penjualan</span>
            </a>
        </form>

        <!-- KPI Row -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Total SKU Aktif</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-slate-950 dark:text-slate-100">
                    {{ $activeSkuCount }}
                </div>
                <div class="mt-1 text-[11px] text-slate-400">Aktif di katalog grosir</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Antrean Siap Kirim</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="1" y="3" width="15" height="13" /><polygon points="16 8 20 8 23 11 23 16 16 16 16 8" /><circle cx="5.5" cy="18.5" r="2.5" /><circle cx="18.5" cy="18.5" r="2.5" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-sky-700 dark:text-sky-400">
                    {{ $summary->readyToShipCount }}
                </div>
                <div class="mt-1 text-[11px] text-slate-400">Dari {{ $summary->totalSubOrders }} sub-order berbayar</div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Omzet Kotor (Subtotal + Ongkir)</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-xl font-extrabold tabular-nums text-slate-950 dark:text-slate-100">
                    Rp {{ number_format($summary->grossRevenue, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-400">
                    Komisi platform: <span class="font-mono font-semibold text-rose-600 dark:text-rose-400">-Rp {{ number_format($summary->commissionTotal, 0, ',', '.') }}</span>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Omzet Bersih Toko</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2" /><line x1="2" y1="10" x2="22" y2="10" /></svg>
                    </span>
                </div>
                <div class="mt-2 font-mono text-xl font-extrabold tabular-nums text-amber-700 dark:text-amber-400">
                    Rp {{ number_format($summary->netRevenue, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-400">Total dikurangi komisi snapshot</div>
            </div>
        </div>

        <!-- Ringkasan Sub-Order Berbayar Terbaru -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-950 dark:text-slate-100">Transaksi Berbayar Terbaru</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Bersumber langsung dari snapshot sub-order toko (status paid/processing/shipped/completed).</p>
                </div>
                <a href="{{ route('tenant.orders.index', ['tenant' => $tenant]) }}" wire:navigate class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400">
                    Lihat Semua Pesanan &rarr;
                </a>
            </div>

            @if ($summary->recentSubOrders->isEmpty())
                <x-empty-state
                    title="Belum Ada Transaksi Berbayar pada Periode Ini"
                    description="Pesanan yang sudah diselesaikan melalui QRIS akan langsung tampil di ringkasan omzet dan dapat diekspor ke CSV."
                />
            @else
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-800">
                    <table class="w-full min-w-[40rem] text-left text-xs">
                        <thead class="bg-slate-950 text-[11px] font-bold tracking-wide text-slate-200">
                            <tr>
                                <th class="px-4 py-3">Pesanan</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Subtotal</th>
                                <th class="px-4 py-3 text-right">Ongkir</th>
                                <th class="px-4 py-3 text-right">Komisi</th>
                                <th class="px-4 py-3 text-right">Omzet Bersih</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900">
                            @foreach ($summary->recentSubOrders as $subOrder)
                                @php
                                    $meta = $subOrderStatusMap[$subOrder->status] ?? ['badge' => 'default', 'label' => $subOrder->status];
                                    $orderCode = 'ORD-'.str_pad((string) $subOrder->order_id, 6, '0', STR_PAD_LEFT);
                                    $net = (int) $subOrder->total - (int) $subOrder->commission_amount;
                                @endphp
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ $orderCode }}</div>
                                        <div class="text-[11px] text-slate-400">{{ $subOrder->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <x-status-badge :status="$meta['badge']">{{ $meta['label'] }}</x-status-badge>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono">Rp {{ number_format($subOrder->subtotal, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono">Rp {{ number_format($subOrder->shipping_fee, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-rose-600 dark:text-rose-400">-Rp {{ number_format($subOrder->commission_amount, 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-extrabold text-amber-700 dark:text-amber-400">Rp {{ number_format($net, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-layouts.tenant>
