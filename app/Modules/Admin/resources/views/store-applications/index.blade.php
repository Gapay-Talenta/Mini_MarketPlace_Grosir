<x-layouts.admin title="Pengajuan Mitra Toko">
    @if (session('status'))
        <div class="mb-5 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-800/70 dark:bg-emerald-950/60 dark:text-emerald-300" role="status">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <polyline points="20 6 9 17 4 12" />
            </svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-800/70 dark:bg-rose-950/60 dark:text-rose-300" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">Antrean Pengajuan Mitra Toko</h1>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                Tinjau pengajuan mandiri dari calon pemilik toko grosir, tetapkan komisi &amp; ongkir awal, lalu setujui atau tolak.
            </p>
        </div>
        <a href="{{ route('admin.stores.create') }}" wire:navigate>
            <x-button variant="secondary">+ Daftarkan Manual</x-button>
        </a>
    </div>

    <!-- Filter Tabs -->
    <div class="mb-5 flex flex-wrap items-center gap-2">
        @php
            $tabs = [
                'pending' => ['label' => 'Menunggu', 'count' => $counts['pending']],
                'approved' => ['label' => 'Disetujui', 'count' => $counts['approved']],
                'rejected' => ['label' => 'Ditolak', 'count' => $counts['rejected']],
                'all' => ['label' => 'Semua', 'count' => array_sum($counts)],
            ];
        @endphp
        @foreach ($tabs as $key => $tab)
            <a
                href="{{ route('admin.store-applications.index', ['status' => $key]) }}"
                wire:navigate
                @class([
                    'inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors',
                    'bg-slate-950 text-amber-400 dark:bg-amber-500 dark:text-slate-950' => $statusFilter === $key,
                    'border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:text-slate-950 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' => $statusFilter !== $key,
                ])
            >
                <span>{{ $tab['label'] }}</span>
                <span class="font-mono text-[11px] opacity-80">{{ $tab['count'] }}</span>
            </a>
        @endforeach
    </div>

    <div class="space-y-4">
        @forelse ($applications as $app)
            @php
                $badgeStatus = match ($app->status) {
                    'approved' => 'active',
                    'rejected' => 'suspended',
                    default => 'pending',
                };
            @endphp
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="text-base font-extrabold text-slate-950 dark:text-slate-100">{{ $app->store_name }}</h2>
                            <x-status-badge :status="$badgeStatus">{{ strtoupper($app->status) }}</x-status-badge>
                        </div>
                        <div class="font-mono text-xs text-slate-500">Slug: {{ $app->store_slug }} &middot; Diajukan {{ $app->created_at?->format('d M Y H:i') }}</div>
                        @if ($app->description)
                            <p class="mt-1.5 max-w-2xl text-xs leading-relaxed text-slate-600 dark:text-slate-400">{{ $app->description }}</p>
                        @endif
                    </div>

                    @if ($app->status === 'approved' && $app->approvedStore)
                        <a href="{{ route('admin.stores.edit', $app->approvedStore) }}" wire:navigate>
                            <x-button variant="secondary" class="min-h-9 px-3 text-xs">Buka Toko Aktif &rarr;</x-button>
                        </a>
                    @endif
                </div>

                <div class="mt-4 grid grid-cols-1 gap-3 rounded-lg border border-slate-100 bg-slate-50/70 p-3.5 text-xs sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-950/50">
                    <div>
                        <div class="text-[11px] font-semibold text-slate-500">Pemilik (Owner)</div>
                        <div class="mt-0.5 font-bold text-slate-900 dark:text-slate-100">{{ $app->pic_name }}</div>
                        <div class="font-mono text-[11px] text-slate-500">{{ $app->pic_email }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] font-semibold text-slate-500">Kontak WhatsApp</div>
                        <div class="mt-0.5 font-mono font-bold text-slate-900 dark:text-slate-100">{{ $app->pic_phone }}</div>
                    </div>
                    <div>
                        <div class="text-[11px] font-semibold text-slate-500">Rekening Pencairan</div>
                        <div class="mt-0.5 font-bold text-slate-900 dark:text-slate-100">{{ $app->bank_name }} <span class="font-mono">&bull;&bull;&bull;&bull; {{ $app->account_last4 }}</span></div>
                        <div class="text-[11px] text-slate-500">a.n. {{ $app->account_holder_name }}</div>
                    </div>
                </div>

                @if ($app->status === 'pending')
                    <div class="mt-4 grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 lg:grid-cols-2 dark:border-slate-800">
                        <!-- Form Setujui -->
                        <form method="POST" action="{{ route('admin.store-applications.approve', $app) }}" class="space-y-3 rounded-lg border border-emerald-200/80 bg-emerald-50/40 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                            @csrf
                            <div class="text-xs font-extrabold text-emerald-900 dark:text-emerald-300">Setujui &amp; Aktifkan Toko</div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <x-input name="commission_rate" label="Komisi Awal (%)" type="number" step="0.01" min="0" max="100" value="10.00" class="font-mono tabular-nums" required />
                                <x-input name="rate_per_kg" label="Ongkir / kg (Rp)" type="number" min="0" step="500" value="8000" class="font-mono tabular-nums" required />
                            </div>
                            <x-button type="submit" variant="primary" class="w-full" data-test="approve-application-{{ $app->id }}">
                                Setujui &amp; Kirim Tautan Aktivasi
                            </x-button>
                        </form>

                        <!-- Form Tolak -->
                        <form method="POST" action="{{ route('admin.store-applications.reject', $app) }}" class="flex flex-col justify-between space-y-3 rounded-lg border border-rose-200/80 bg-rose-50/40 p-4 dark:border-rose-900/60 dark:bg-rose-950/20">
                            @csrf
                            <div>
                                <div class="mb-2 text-xs font-extrabold text-rose-900 dark:text-rose-300">Tolak Pengajuan</div>
                                <x-input name="rejection_reason" label="Alasan Penolakan" placeholder="Contoh: Data rekening atau identitas gudang belum lengkap" required />
                            </div>
                            <x-button type="submit" variant="danger-outline" class="w-full" data-test="reject-application-{{ $app->id }}">
                                Tolak Pengajuan
                            </x-button>
                        </form>
                    </div>
                @elseif ($app->status === 'rejected' && $app->rejection_reason)
                    <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-300">
                        <strong>Alasan Penolakan:</strong> {{ $app->rejection_reason }}
                        @if ($app->reviewer)
                            <span class="ms-1 text-rose-600/80 dark:text-rose-400">({{ $app->reviewer->name }})</span>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <x-empty-state
                title="Belum Ada Pengajuan Mitra Toko"
                description="Pengajuan baru yang dikirim calon pemilik toko melalui halaman /daftar-mitra akan muncul di antrean ini."
            />
        @endforelse
    </div>
</x-layouts.admin>
