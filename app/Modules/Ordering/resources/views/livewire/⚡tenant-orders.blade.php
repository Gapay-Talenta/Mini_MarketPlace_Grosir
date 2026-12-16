<?php

use App\Models\Store;
use App\Models\StoreAdmin;
use App\Models\SubOrder;
use App\Modules\Ordering\Exceptions\SubOrderTransitionException;
use App\Modules\Ordering\Services\SubOrderFulfillmentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Panel manajemen pesanan masuk & pengiriman milik portal tenant.
 *
 * - `booted()` memverifikasi keanggotaan `store_admins` dan mengisi `TenantContext`
 *   pada setiap request Livewire agar global scope `BelongsToTenant` selalu aktif.
 * - Mendengarkan channel privat Reverb `tenant.{storeId}.orders` (event `OrderStatusUpdated`)
 *   dengan polling cadangan 15 detik agar UI tetap sinkron.
 */
new class extends Component
{
    #[Locked]
    public int $storeId = 0;

    public string $statusFilter = 'active';

    /** @var array<int, int|string> */
    public array $estimateDays = [];

    public string $feedback = '';

    public function mount(int $storeId): void
    {
        $this->storeId = $storeId;
    }

    public function booted(): void
    {
        $user = Auth::user();
        $isMember = $user !== null
            && $user->isActive()
            && $user->hasVerifiedEmail()
            && StoreAdmin::query()
                ->where('user_id', $user->id)
                ->where('store_id', $this->storeId)
                ->exists();

        abort_unless($isMember, 403);

        $store = Store::query()->findOrFail($this->storeId);
        abort_unless($store->isActive(), 403);

        app(TenantContext::class)->set($store);
    }

    public function dehydrate(): void
    {
        app(TenantContext::class)->clear();
    }

    #[On('echo-private:tenant.{storeId}.orders,.OrderStatusUpdated')]
    public function refreshFromBroadcast(): void
    {
        unset($this->subOrders, $this->counts);
    }

    /**
     * @return Collection<int, SubOrder>
     */
    #[Computed]
    public function subOrders(): Collection
    {
        $query = SubOrder::query()
            ->with([
                'order:id,user_id,status,created_at',
                'order.shippingAddress',
                'items' => fn ($q) => $q->orderBy('id'),
            ])
            ->latest('id');

        if ($this->statusFilter === 'active') {
            $query->whereIn('status', ['paid', 'processing', 'shipped']);
        } elseif (in_array($this->statusFilter, ['paid', 'processing', 'shipped', 'completed'], true)) {
            $query->where('status', $this->statusFilter);
        }

        /** @var Collection<int, SubOrder> $list */
        $list = $query->limit(50)->get();

        foreach ($list as $subOrder) {
            if (! isset($this->estimateDays[$subOrder->id])) {
                $this->estimateDays[$subOrder->id] = $subOrder->estimate_days ?? 2;
            }
        }

        return $list;
    }

    /**
     * @return array{active: int, paid: int, processing: int, shipped: int, completed: int}
     */
    #[Computed]
    public function counts(): array
    {
        $rows = SubOrder::query()
            ->selectRaw('status, COUNT(*) as total')
            ->whereIn('status', ['paid', 'processing', 'shipped', 'completed'])
            ->groupBy('status')
            ->pluck('total', 'status');

        $paid = (int) ($rows['paid'] ?? 0);
        $processing = (int) ($rows['processing'] ?? 0);
        $shipped = (int) ($rows['shipped'] ?? 0);
        $completed = (int) ($rows['completed'] ?? 0);

        return [
            'active' => $paid + $processing + $shipped,
            'paid' => $paid,
            'processing' => $processing,
            'shipped' => $shipped,
            'completed' => $completed,
        ];
    }

    public function startProcessing(int $subOrderId): void
    {
        $this->resetErrorBag('transition');
        $this->feedback = '';

        $subOrder = SubOrder::query()->findOrFail($subOrderId);
        Gate::authorize('update', $subOrder);

        try {
            app(SubOrderFulfillmentService::class)->markProcessing($subOrder);
            $this->feedback = "Sub-order #{$subOrder->id} kini berstatus Diproses Toko.";
        } catch (SubOrderTransitionException $e) {
            $this->addError('transition', $e->getMessage());
        }

        unset($this->subOrders, $this->counts);
    }

    public function shipOrder(int $subOrderId): void
    {
        $this->resetErrorBag('transition');
        $this->feedback = '';

        $subOrder = SubOrder::query()->findOrFail($subOrderId);
        Gate::authorize('update', $subOrder);

        $days = (int) ($this->estimateDays[$subOrderId] ?? 0);

        try {
            app(SubOrderFulfillmentService::class)->markShipped($subOrder, $days);
            $this->feedback = "Sub-order #{$subOrder->id} telah dikirim (estimasi {$days} hari).";
        } catch (SubOrderTransitionException $e) {
            $this->addError('transition', $e->getMessage());
        }

        unset($this->subOrders, $this->counts);
    }

    public function completeOrder(int $subOrderId): void
    {
        $this->resetErrorBag('transition');
        $this->feedback = '';

        $subOrder = SubOrder::query()->findOrFail($subOrderId);
        Gate::authorize('update', $subOrder);

        try {
            app(SubOrderFulfillmentService::class)->markCompleted($subOrder);
            $this->feedback = "Sub-order #{$subOrder->id} ditandai Selesai.";
        } catch (SubOrderTransitionException $e) {
            $this->addError('transition', $e->getMessage());
        }

        unset($this->subOrders, $this->counts);
    }
};
?>

@php
    $counts = $this->counts;
    $statusMap = [
        'paid' => ['badge' => 'pending', 'label' => 'Perlu Diproses'],
        'processing' => ['badge' => 'sky', 'label' => 'Sedang Dikemas'],
        'shipped' => ['badge' => 'sky', 'label' => 'Sedang Dikirim'],
        'completed' => ['badge' => 'active', 'label' => 'Selesai'],
        'pending_payment' => ['badge' => 'default', 'label' => 'Belum Dibayar'],
        'expired' => ['badge' => 'suspended', 'label' => 'Kedaluwarsa'],
        'cancelled' => ['badge' => 'suspended', 'label' => 'Dibatalkan'],
    ];

    $tabs = [
        'active' => 'Semua Aktif',
        'paid' => 'Dibayar',
        'processing' => 'Diproses',
        'shipped' => 'Dikirim',
        'completed' => 'Selesai',
    ];
@endphp

<div wire:poll.15s="refreshFromBroadcast" class="space-y-4" aria-label="Daftar pesanan toko">
    @if ($feedback !== '')
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-300">
            {{ $feedback }}
        </div>
    @endif

    @error('transition')
        <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
            {{ $message }}
        </div>
    @enderror

    <!-- Filter Status Tabs -->
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($tabs as $key => $label)
            <button
                type="button"
                wire:key="tab-{{ $key }}"
                wire:click="$set('statusFilter', '{{ $key }}')"
                @class([
                    'inline-flex items-center gap-2 rounded-lg border px-3.5 py-2 text-xs font-bold transition-colors',
                    'border-amber-500 bg-amber-500 text-slate-950' => $statusFilter === $key,
                    'border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => $statusFilter !== $key,
                ])
            >
                <span>{{ $label }}</span>
                <span @class([
                    'rounded-full px-1.5 py-0.5 font-mono text-[10px]',
                    'bg-slate-950/15 text-slate-950' => $statusFilter === $key,
                    'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => $statusFilter !== $key,
                ])>
                    {{ $counts[$key] }}
                </span>
            </button>
        @endforeach
    </div>

    @if ($this->subOrders->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Belum Ada Sub-Order di Status Ini"
                description="Pesanan yang sudah dibayar oleh pembeli melalui QRIS akan muncul otomatis di sini."
            />
        </div>
    @else
        <div class="space-y-4">
            @foreach ($this->subOrders as $subOrder)
                @php
                    $meta = $statusMap[$subOrder->status] ?? ['badge' => 'default', 'label' => $subOrder->status];
                    $orderCode = 'ORD-'.str_pad((string) $subOrder->order_id, 6, '0', STR_PAD_LEFT);
                    $netAmount = (int) $subOrder->total - (int) $subOrder->commission_amount;
                    $address = $subOrder->order?->shippingAddress;
                @endphp
                <article
                    wire:key="tenant-suborder-{{ $subOrder->id }}"
                    class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-5 py-3.5 dark:border-slate-800 dark:bg-slate-950/60">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="font-mono text-sm font-black text-slate-950 dark:text-white">
                                {{ $orderCode }} <span class="text-xs font-semibold text-slate-500">#{{ $subOrder->id }}</span>
                            </span>
                            <x-status-badge :status="$meta['badge']">{{ $meta['label'] }}</x-status-badge>
                            <span class="text-[11px] text-slate-500">
                                {{ $subOrder->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                            </span>
                        </div>

                        <div class="text-right font-mono text-xs">
                            <span class="text-slate-500">Bersih Toko:</span>
                            <strong class="text-sm font-black text-amber-700 dark:text-amber-400">
                                Rp {{ number_format($netAmount, 0, ',', '.') }}
                            </strong>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 p-5 lg:grid-cols-12">
                        <!-- Daftar Item Snapshot -->
                        <div class="space-y-3 lg:col-span-7">
                            <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                                @foreach ($subOrder->items as $item)
                                    <li wire:key="suborder-item-{{ $item->id }}" class="flex items-center justify-between gap-3 px-3.5 py-2.5 text-xs">
                                        <div>
                                            <p class="font-bold text-slate-900 dark:text-slate-100">{{ $item->product_name }}</p>
                                            <p class="font-mono text-[11px] text-slate-500">
                                                {{ $item->qty }} {{ $item->sales_unit }} &times; Rp {{ number_format($item->price_amount, 0, ',', '.') }}
                                                @if ($item->price_type === 'grosir')
                                                    <span class="ms-1 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900 dark:bg-amber-950 dark:text-amber-300">Grosir</span>
                                                @endif
                                            </p>
                                        </div>
                                        <span class="font-mono font-bold text-slate-900 dark:text-slate-100">
                                            Rp {{ number_format($item->line_total, 0, ',', '.') }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>

                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-600 dark:text-slate-400">
                                <span>Subtotal: <strong class="font-mono">Rp {{ number_format($subOrder->subtotal, 0, ',', '.') }}</strong></span>
                                <span>Ongkir: <strong class="font-mono">Rp {{ number_format($subOrder->shipping_fee, 0, ',', '.') }}</strong></span>
                                <span>Komisi ({{ rtrim(rtrim($subOrder->commission_rate_percent, '0'), '.') }}%): <strong class="font-mono text-rose-600 dark:text-rose-400">-Rp {{ number_format($subOrder->commission_amount, 0, ',', '.') }}</strong></span>
                            </div>
                        </div>

                        <!-- Alamat & Kontrol Pengiriman -->
                        <div class="flex flex-col justify-between gap-3 rounded-lg bg-slate-50 p-4 text-xs dark:bg-slate-950/60 lg:col-span-5">
                            @if ($address)
                                <div class="space-y-1">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tujuan Pengiriman</p>
                                    <p class="font-bold text-slate-900 dark:text-slate-100">
                                        {{ $address->receiver_name }}
                                        <span class="ms-1 font-mono font-normal text-slate-500">({{ $address->phone }})</span>
                                    </p>
                                    <p class="leading-relaxed text-slate-600 dark:text-slate-300">
                                        {{ $address->address_line }}, {{ $address->city }} {{ $address->postal_code }}
                                    </p>
                                    @if ($address->notes)
                                        <p class="text-[11px] italic text-slate-500">Catatan: {{ $address->notes }}</p>
                                    @endif
                                </div>
                            @endif

                            <div class="border-t border-slate-200 pt-3 dark:border-slate-800">
                                @if ($subOrder->status === 'paid')
                                    <x-button
                                        type="button"
                                        variant="primary"
                                        class="w-full"
                                        data-test="process-suborder-{{ $subOrder->id }}"
                                        wire:click="startProcessing({{ $subOrder->id }})"
                                        wire:loading.attr="disabled"
                                    >
                                        Mulai Proses / Kemas Pesanan
                                    </x-button>
                                @elseif ($subOrder->status === 'processing')
                                    <div class="space-y-2">
                                        <label for="estimate-{{ $subOrder->id }}" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300">
                                            Estimasi Pengiriman (Hari)
                                        </label>
                                        <div class="flex items-center gap-2">
                                            <input
                                                id="estimate-{{ $subOrder->id }}"
                                                type="number"
                                                min="1"
                                                max="30"
                                                wire:model="estimateDays.{{ $subOrder->id }}"
                                                class="w-24 rounded-md border border-slate-300 bg-white px-2.5 py-2 font-mono text-xs font-bold text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                            />
                                            <x-button
                                                type="button"
                                                variant="primary"
                                                class="flex-1"
                                                data-test="ship-suborder-{{ $subOrder->id }}"
                                                wire:click="shipOrder({{ $subOrder->id }})"
                                                wire:loading.attr="disabled"
                                            >
                                                Tandai Dikirim &rarr;
                                            </x-button>
                                        </div>
                                    </div>
                                @elseif ($subOrder->status === 'shipped')
                                    <div class="space-y-2">
                                        <p class="text-[11px] text-sky-800 dark:text-sky-300">
                                            Dikirim {{ $subOrder->shipped_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                            &middot; Estimasi <strong>{{ $subOrder->estimate_days }} hari</strong>
                                        </p>
                                        <button
                                            type="button"
                                            data-test="complete-suborder-{{ $subOrder->id }}"
                                            wire:click="completeOrder({{ $subOrder->id }})"
                                            wire:confirm="Tandai pengiriman ini sebagai selesai?"
                                            wire:loading.attr="disabled"
                                            class="flex min-h-9 w-full items-center justify-center rounded-md border border-emerald-300 bg-emerald-50 px-3 text-xs font-bold text-emerald-800 transition hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
                                        >
                                            Tandai Selesai
                                        </button>
                                    </div>
                                @elseif ($subOrder->status === 'completed')
                                    <p class="font-semibold text-emerald-700 dark:text-emerald-400">
                                        Selesai diterima pada {{ $subOrder->completed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                                    </p>
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
