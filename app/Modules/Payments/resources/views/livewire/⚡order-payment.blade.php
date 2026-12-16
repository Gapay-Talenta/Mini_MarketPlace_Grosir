<?php

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\OrderCancellationService;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Support\QrisSvgBuilder;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Komponen halaman pembayaran QRIS dinamis milik pembeli.
 *
 * - Menginisiasi tagihan QRIS secara idempoten saat order `pending_payment` dimuat.
 * - Mengevaluasi lazy expiry setiap muat dan polling ringan (`wire:poll.5s`).
 * - Menyediakan tombol pembatalan (`release_cancel`) serta simulator sandbox lokal.
 */
new class extends Component
{
    #[Locked]
    public int $orderId;

    public string $gatewayError = '';

    public function mount(int $orderId): void
    {
        $this->orderId = $orderId;

        $order = $this->resolveAuthorizedOrder('pay');
        $order = app(OrderCancellationService::class)->expireIfPastDue($order);

        if ($order->status === 'pending_payment') {
            $this->initiateCharge($order);
        }
    }

    #[Computed]
    public function order(): Order
    {
        return $this->resolveAuthorizedOrder('view')->load([
            'payment.latestAttempt',
            'subOrders' => fn ($query) => $query->withoutGlobalScope('tenant')->orderBy('id'),
            'subOrders.store:id,name,slug',
        ]);
    }

    #[Computed]
    public function isSandbox(): bool
    {
        return app(PaymentService::class)->canSimulateSandbox();
    }

    #[Computed]
    public function merchantNmid(): string
    {
        return (string) config('services.payments.merchant_nmid', 'ID1020008821');
    }

    public function retryInitiate(): void
    {
        $order = $this->resolveAuthorizedOrder('pay');
        $order = app(OrderCancellationService::class)->expireIfPastDue($order);

        if ($order->status === 'pending_payment') {
            $this->initiateCharge($order);
        }

        unset($this->order);
    }

    public function refreshStatus(): void
    {
        $order = $this->resolveAuthorizedOrder('view');
        app(OrderCancellationService::class)->expireIfPastDue($order);

        unset($this->order);
    }

    public function simulateSuccess(): void
    {
        $this->resetErrorBag('payment');
        $order = $this->resolveAuthorizedOrder('pay');
        $payment = $order->payment;

        if (! $payment instanceof Payment) {
            return;
        }

        try {
            app(PaymentService::class)->simulateSandboxSettlement($payment);
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }

        unset($this->order);
    }

    public function simulateExpired(): void
    {
        $this->resetErrorBag('payment');
        $order = $this->resolveAuthorizedOrder('pay');
        $payment = $order->payment;

        if (! $payment instanceof Payment) {
            return;
        }

        try {
            app(PaymentService::class)->simulateSandboxExpiry($payment);
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }

        unset($this->order);
    }

    public function cancelOrder(): void
    {
        $this->resetErrorBag('payment');
        $order = $this->resolveAuthorizedOrder('cancel');

        try {
            app(OrderCancellationService::class)->cancelByBuyer($order);
        } catch (CheckoutException $e) {
            $this->addError('payment', $e->getMessage());
        }

        unset($this->order);
    }

    private function initiateCharge(Order $order): void
    {
        $this->gatewayError = '';

        try {
            app(PaymentService::class)->initiate($order);
        } catch (PaymentException $e) {
            $this->gatewayError = $e->getMessage();
        }
    }

    private function resolveAuthorizedOrder(string $ability): Order
    {
        $order = Order::query()->findOrFail($this->orderId);
        Gate::authorize($ability, $order);

        return $order;
    }
};
?>

@php
    $order = $this->order;
    $payment = $order->payment;
    $attempt = $payment?->latestAttempt;
    $isPending = $order->status === 'pending_payment';
    $isPaid = in_array($order->status, ['paid', 'completed'], true);
    $isExpired = $order->status === 'expired';
    $isCancelled = $order->status === 'cancelled';

    $qrPayload = $attempt instanceof PaymentAttempt ? $attempt->qr_payload : '';
    $isQrImageUrl = str_starts_with($qrPayload, 'https://');
    $qrMatrix = (! $isQrImageUrl && $qrPayload !== '') ? QrisSvgBuilder::matrixFor($qrPayload) : [];
    $providerLabel = $payment?->provider === 'midtrans' ? 'MIDTRANS QRIS' : 'FAKE QRIS SANDBOX';
    $expiresAtEpoch = $attempt?->expires_at?->timestamp;
@endphp

<div
    @if ($isPending) wire:poll.5s="refreshStatus" @endif
    class="grid grid-cols-1 gap-6 lg:grid-cols-12"
    aria-label="Pembayaran QRIS pesanan"
>
    <!-- Kolom Kiri: Kartu QRIS Utama & Status -->
    <div class="space-y-4 lg:col-span-7">
        @error('payment')
            <div
                role="alert"
                class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
            >
                {{ $message }}
            </div>
        @enderror

        @if ($isPaid)
            <section class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-6 text-center shadow-2xs dark:border-emerald-900/60 dark:bg-emerald-950/30">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-emerald-600 text-white">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <h2 class="text-lg font-black text-emerald-950 dark:text-emerald-200">
                    Pembayaran QRIS Terverifikasi
                </h2>
                <p class="mt-1 text-xs text-emerald-800 dark:text-emerald-300">
                    Dana sebesar <strong class="font-mono">Rp {{ number_format((int) ($payment?->amount ?? $order->grand_total), 0, ',', '.') }}</strong> telah diterima.
                    Seluruh sub-order toko kini berstatus <strong>Sudah Dibayar</strong> dan siap diproses.
                </p>
                @if ($payment?->settled_at)
                    <p class="mt-2 font-mono text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                        Diselesaikan pada {{ $payment->settled_at->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB
                    </p>
                @endif
                <div class="mt-5 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('orders.show', ['order' => $order->id]) }}" wire:navigate>
                        <x-button variant="primary">Lihat Detail &amp; Status Pesanan &rarr;</x-button>
                    </a>
                    <a
                        href="{{ route('orders.index') }}"
                        wire:navigate
                        class="inline-flex min-h-10 items-center rounded-md border border-emerald-300 bg-white px-4 text-xs font-bold text-emerald-900 transition hover:bg-emerald-100 dark:border-emerald-800 dark:bg-slate-900 dark:text-emerald-300"
                    >
                        Riwayat Pesanan
                    </a>
                </div>
            </section>
        @elseif ($isExpired)
            <section class="rounded-xl border border-rose-200 bg-rose-50/70 p-6 text-center shadow-2xs dark:border-rose-900/60 dark:bg-rose-950/30">
                <h2 class="text-lg font-black text-rose-950 dark:text-rose-200">
                    Tagihan QRIS Kedaluwarsa
                </h2>
                <p class="mt-1.5 text-xs leading-relaxed text-rose-800 dark:text-rose-300">
                    Batas waktu pembayaran telah berakhir. Pesanan ditandai kedaluwarsa dan seluruh stok produk grosir telah dikembalikan secara otomatis.
                </p>
                <div class="mt-5 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('catalog.index') }}" wire:navigate>
                        <x-button variant="primary">Belanja Ulang di Katalog</x-button>
                    </a>
                    <a
                        href="{{ route('orders.show', ['order' => $order->id]) }}"
                        wire:navigate
                        class="inline-flex min-h-10 items-center rounded-md border border-slate-300 bg-white px-4 text-xs font-bold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300"
                    >
                        Detail Pesanan
                    </a>
                </div>
            </section>
        @elseif ($isCancelled)
            <section class="rounded-xl border border-slate-200 bg-slate-50 p-6 text-center shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-lg font-black text-slate-900 dark:text-slate-100">
                    Pesanan Dibatalkan
                </h2>
                <p class="mt-1.5 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    Pesanan ini telah Anda batalkan sebelum dibayar. Stok produk yang sempat dicadangkan telah dikembalikan otomatis.
                </p>
                <div class="mt-5 flex flex-wrap justify-center gap-3">
                    <a href="{{ route('catalog.index') }}" wire:navigate>
                        <x-button variant="primary">Jelajahi Katalog Grosir</x-button>
                    </a>
                </div>
            </section>
        @elseif ($gatewayError !== '')
            <section class="rounded-xl border border-rose-200 bg-white p-6 text-center shadow-2xs dark:border-rose-900/60 dark:bg-slate-900">
                <h2 class="text-base font-extrabold text-rose-800 dark:text-rose-300">
                    Gagal Memuat QRIS Dinamis
                </h2>
                <p class="mt-1.5 text-xs text-slate-600 dark:text-slate-400">
                    {{ $gatewayError }}
                </p>
                <div class="mt-4 flex flex-wrap justify-center gap-2.5">
                    <x-button type="button" variant="primary" wire:click="retryInitiate" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="retryInitiate">Coba Buat QRIS Lagi</span>
                        <span wire:loading wire:target="retryInitiate">Menghubungi Gateway...</span>
                    </x-button>
                </div>
            </section>
        @elseif ($payment instanceof Payment && $attempt instanceof PaymentAttempt)
            <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                <!-- Header Status & Countdown -->
                <div class="mb-5 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-950 dark:text-slate-100">
                            Scan QRIS untuk Membayar
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Ref: <span class="font-mono font-semibold text-slate-700 dark:text-slate-300">{{ $attempt->provider_reference }}</span>
                        </p>
                    </div>

                    @if ($expiresAtEpoch !== null)
                        <div
                            x-data="{
                                remaining: Math.max(0, {{ $expiresAtEpoch }} - Math.floor(Date.now() / 1000)),
                                timer: null,
                                init() {
                                    this.timer = setInterval(() => {
                                        this.remaining = Math.max(0, {{ $expiresAtEpoch }} - Math.floor(Date.now() / 1000));
                                        if (this.remaining === 0) {
                                            clearInterval(this.timer);
                                            $wire.refreshStatus();
                                        }
                                    }, 1000);
                                },
                                formatted() {
                                    const m = String(Math.floor(this.remaining / 60)).padStart(2, '0');
                                    const s = String(this.remaining % 60).padStart(2, '0');
                                    return m + ':' + s;
                                }
                            }"
                            class="inline-flex items-center gap-1.5 rounded-full border border-amber-300 bg-amber-50 px-3 py-1 font-mono text-xs font-extrabold text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300"
                        >
                            <span>Sisa Waktu</span>
                            <span x-text="formatted()">--:--</span>
                        </div>
                    @endif
                </div>

                <!-- Kartu Visual QRIS -->
                <div class="mx-auto max-w-xs rounded-xl border-2 border-slate-900/10 bg-white p-4 text-center shadow-sm dark:border-slate-700 dark:bg-slate-950">
                    <div class="mb-3 flex items-center justify-between border-b border-slate-200 pb-2 dark:border-slate-800">
                        <span class="text-sm font-black tracking-widest text-slate-950 dark:text-white">QRIS</span>
                        <span class="font-mono text-[10px] font-bold uppercase text-slate-500">{{ $providerLabel }}</span>
                    </div>

                    <div class="mx-auto flex items-center justify-center rounded-lg bg-white p-2">
                        @if ($isQrImageUrl)
                            <img
                                src="{{ $qrPayload }}"
                                alt="Kode QRIS Dinamis {{ $order->orderCode() }}"
                                class="h-52 w-52 object-contain"
                            />
                        @else
                            <svg
                                viewBox="0 0 210 210"
                                class="h-52 w-52"
                                role="img"
                                aria-label="QR Code QRIS Dinamis {{ $order->orderCode() }}"
                            >
                                <rect width="210" height="210" fill="#FFFFFF" />
                                <!-- Finder Patterns -->
                                <rect x="8" y="8" width="56" height="56" rx="6" fill="none" stroke="#0F172A" stroke-width="8" />
                                <rect x="22" y="22" width="28" height="28" rx="3" fill="#0F172A" />
                                <rect x="146" y="8" width="56" height="56" rx="6" fill="none" stroke="#0F172A" stroke-width="8" />
                                <rect x="160" y="22" width="28" height="28" rx="3" fill="#0F172A" />
                                <rect x="8" y="146" width="56" height="56" rx="6" fill="none" stroke="#0F172A" stroke-width="8" />
                                <rect x="22" y="160" width="28" height="28" rx="3" fill="#0F172A" />

                                <!-- Deterministic Data Modules -->
                                <g fill="#0F172A">
                                    @foreach ($qrMatrix as $rIdx => $row)
                                        @foreach ($row as $cIdx => $active)
                                            @if ($active)
                                                <rect x="{{ $cIdx * 10 }}" y="{{ $rIdx * 10 }}" width="9" height="9" rx="1.5" />
                                            @endif
                                        @endforeach
                                    @endforeach
                                </g>

                                <!-- Center Niagros Amber Badge -->
                                <rect x="82" y="82" width="46" height="46" rx="10" fill="#F59E0B" stroke="#FFFFFF" stroke-width="4" />
                                <path d="M95 100L105 94L115 100V111L105 117L95 111V100Z" fill="none" stroke="#0F172A" stroke-width="2.5" />
                            </svg>
                        @endif
                    </div>

                    <p class="mt-2.5 font-mono text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                        NMID: {{ $this->merchantNmid }}
                    </p>
                    <p class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">
                        Berlaku hingga {{ $attempt->expires_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB
                    </p>
                </div>

                <!-- Payload EMVCo (untuk audit & uji) -->
                @if (! $isQrImageUrl)
                    <details class="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs dark:border-slate-800 dark:bg-slate-950/60">
                        <summary class="cursor-pointer font-bold text-slate-700 dark:text-slate-300">
                            Lihat String EMVCo QRIS Dinamis
                        </summary>
                        <p class="mt-2 break-all font-mono text-[11px] leading-relaxed text-slate-600 dark:text-slate-400" data-test="qris-payload">
                            {{ $qrPayload }}
                        </p>
                    </details>
                @endif

                <!-- Simulator Sandbox (hanya tampil bila gateway mode sandbox) -->
                @if ($this->isSandbox)
                    <div class="mt-5 rounded-xl border-2 border-dashed border-amber-300 bg-amber-50/50 p-4 dark:border-amber-800/80 dark:bg-amber-950/20">
                        <div class="mb-2.5 flex items-center justify-between">
                            <span class="text-xs font-extrabold text-amber-950 dark:text-amber-300">
                                Simulator Pembayaran Sandbox (Demo / Lokal)
                            </span>
                            <span class="rounded bg-amber-200 px-1.5 py-0.5 font-mono text-[10px] font-bold text-amber-950 dark:bg-amber-900 dark:text-amber-200">
                                SANDBOX
                            </span>
                        </div>
                        <p class="mb-3 text-[11px] leading-relaxed text-amber-900/90 dark:text-amber-200/80">
                            Gunakan tombol di bawah untuk menirukan callback settlement atau kedaluwarsa tanpa harus memindai QRIS nyata.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <x-button
                                type="button"
                                variant="primary"
                                class="flex-1"
                                data-test="simulate-pay-button"
                                wire:click="simulateSuccess"
                                wire:loading.attr="disabled"
                            >
                                <span wire:loading.remove wire:target="simulateSuccess">Simulasi Bayar Sukses</span>
                                <span wire:loading wire:target="simulateSuccess">Memverifikasi...</span>
                            </x-button>

                            <button
                                type="button"
                                data-test="simulate-expire-button"
                                wire:click="simulateExpired"
                                wire:loading.attr="disabled"
                                class="inline-flex min-h-10 flex-1 items-center justify-center rounded-md border border-slate-300 bg-white px-3.5 text-xs font-bold text-slate-700 transition hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                Simulasi Kedaluwarsa
                            </button>
                        </div>
                    </div>
                @endif
            </section>
        @endif
    </div>

    <!-- Kolom Kanan: Ringkasan Tagihan & Tombol Batalkan -->
    <aside class="lg:col-span-5">
        <div class="sticky top-20 space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                Ringkasan Pembayaran
            </h2>

            <dl class="space-y-2.5 border-y border-slate-200 py-4 text-xs dark:border-slate-800">
                <div class="flex items-center justify-between">
                    <dt class="text-slate-500">Kode Pesanan</dt>
                    <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $order->orderCode() }}</dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-slate-500">Subtotal Produk</dt>
                    <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                        Rp {{ number_format($order->subtotal, 0, ',', '.') }}
                    </dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-slate-500">Total Ongkir</dt>
                    <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                        Rp {{ number_format($order->shipping_total, 0, ',', '.') }}
                    </dd>
                </div>
            </dl>

            <div class="flex items-baseline justify-between">
                <span class="text-sm font-bold text-slate-800 dark:text-slate-100">Total Tagihan QRIS</span>
                <span class="font-mono text-2xl font-black text-slate-950 dark:text-white" data-test="payment-amount">
                    Rp {{ number_format((int) ($payment?->amount ?? $order->grand_total), 0, ',', '.') }}
                </span>
            </div>

            <!-- Rincian Sub-Order -->
            <div class="space-y-2 rounded-lg bg-slate-50 p-3 text-xs dark:bg-slate-950/60">
                <p class="font-bold text-slate-700 dark:text-slate-300">
                    Termasuk {{ $order->subOrders->count() }} Sub-Order Toko:
                </p>
                <ul class="space-y-1.5">
                    @foreach ($order->subOrders as $subOrder)
                        <li wire:key="pay-suborder-{{ $subOrder->id }}" class="flex items-center justify-between text-slate-600 dark:text-slate-400">
                            <span class="truncate">{{ $subOrder->store?->name ?? 'Toko #'.$subOrder->store_id }}</span>
                            <span class="shrink-0 font-mono font-semibold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format($subOrder->total, 0, ',', '.') }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if ($isPending)
                <div class="space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <button
                        type="button"
                        wire:click="refreshStatus"
                        class="flex min-h-9 w-full items-center justify-center rounded-md border border-slate-300 px-3 text-xs font-bold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        Cek Status Pembayaran
                    </button>

                    <button
                        type="button"
                        data-test="cancel-order-button"
                        wire:click="cancelOrder"
                        wire:confirm="Yakin ingin membatalkan pesanan ini? Stok produk akan dikembalikan otomatis."
                        wire:loading.attr="disabled"
                        class="flex min-h-9 w-full items-center justify-center rounded-md border border-rose-200 bg-rose-50 px-3 text-xs font-bold text-rose-700 transition hover:bg-rose-100 disabled:opacity-50 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300 dark:hover:bg-rose-950/70"
                    >
                        Batalkan Pesanan
                    </button>
                </div>
            @endif
        </div>
    </aside>
</div>
