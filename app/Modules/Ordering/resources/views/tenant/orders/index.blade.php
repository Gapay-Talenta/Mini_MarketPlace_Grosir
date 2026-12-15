<x-layouts.tenant title="Pesanan & Pengiriman" :tenant="$tenant">
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <div>
                <h1 class="text-xl font-extrabold tracking-tight text-slate-950 dark:text-slate-100">
                    Pesanan Masuk &amp; Pengiriman
                </h1>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Kelola pesanan yang sudah dibayar untuk <strong class="text-slate-700 dark:text-slate-200">{{ $tenant->name }}</strong>
                    secara realtime (channel <span class="font-mono">tenant.{{ $tenant->id }}.orders</span>).
                </p>
            </div>

            <a href="{{ route('tenant.dashboard', ['tenant' => $tenant]) }}" wire:navigate>
                <x-button variant="secondary">&larr; Dashboard &amp; Omzet</x-button>
            </a>
        </div>

        <livewire:ordering::tenant-orders :store-id="$tenant->id" />
    </div>
</x-layouts.tenant>
