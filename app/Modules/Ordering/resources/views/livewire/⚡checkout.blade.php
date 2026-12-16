<?php

use App\Models\User;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Data\ShippingAddressData;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Komponen halaman checkout atomik multi-toko.
 *
 * - Membawa `idempotencyKey` UUID stabil per muat komponen (klik ganda tidak mendobelkan order).
 * - Memvalidasi alamat pengiriman dan menyerahkan eksekusi atomik ke `CheckoutService`.
 */
new class extends Component
{
    #[Locked]
    public string $idempotencyKey = '';

    public string $receiverName = '';

    public string $phone = '';

    public string $addressLine = '';

    public string $city = '';

    public string $postalCode = '';

    public string $notes = '';

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();

        $user = $this->authenticatedUser();

        if ($user instanceof User) {
            $this->receiverName = (string) $user->name;
            $this->phone = (string) ($user->phone ?? '');
        }
    }

    #[Computed]
    public function cart(): CartView
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User) {
            return new CartView([], [], 0, 0, 0, false);
        }

        return app(CartService::class)->view($user);
    }

    public function placeOrder(): void
    {
        $user = $this->authenticatedUser();

        if (! $user instanceof User) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        abort_unless($user->isActive(), 403);

        $this->resetErrorBag('checkout');

        $rateLimitKey = 'checkout-submit:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, 10)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            $this->addError('checkout', "Terlalu banyak percobaan checkout. Coba lagi dalam {$seconds} detik.");

            return;
        }

        RateLimiter::hit($rateLimitKey, 60);

        $validated = $this->validate(
            rules: [
                'receiverName' => ['required', 'string', 'max:120'],
                'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{8,20}$/'],
                'addressLine' => ['required', 'string', 'min:10', 'max:500'],
                'city' => ['required', 'string', 'max:80'],
                'postalCode' => ['required', 'string', 'regex:/^[0-9]{5,10}$/'],
                'notes' => ['nullable', 'string', 'max:500'],
            ],
            messages: [
                'receiverName.required' => 'Nama penerima wajib diisi.',
                'phone.required' => 'Nomor HP penerima wajib diisi.',
                'phone.regex' => 'Format nomor HP tidak valid (8–20 karakter angka/simbol telepon).',
                'addressLine.required' => 'Alamat lengkap pengiriman wajib diisi.',
                'addressLine.min' => 'Alamat lengkap minimal 10 karakter agar kurir mudah menemukan lokasi.',
                'city.required' => 'Kota/Kabupaten wajib diisi.',
                'postalCode.required' => 'Kode pos wajib diisi.',
                'postalCode.regex' => 'Kode pos harus berupa 5–10 digit angka.',
            ],
        );

        $address = ShippingAddressData::fromArray([
            'receiver_name' => $validated['receiverName'],
            'phone' => $validated['phone'],
            'address_line' => $validated['addressLine'],
            'city' => $validated['city'],
            'postal_code' => $validated['postalCode'],
            'notes' => $validated['notes'] ?? null,
        ]);

        try {
            $result = app(CheckoutService::class)->checkout(
                user: $user,
                address: $address,
                idempotencyKey: $this->idempotencyKey,
            );
        } catch (CheckoutException $e) {
            unset($this->cart);
            $this->addError('checkout', $e->getMessage());

            return;
        }

        $this->dispatch('cart-updated');
        session()->flash(
            'order_created',
            $result->isReplay
                ? 'Pesanan sudah tercatat sebelumnya. Silakan lanjutkan pembayaran.'
                : 'Pesanan berhasil dibuat! Stok telah diamankan untuk pesanan Anda.',
        );

        $this->redirectRoute('orders.show', ['order' => $result->order->id], navigate: true);
    }

    private function authenticatedUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
};
?>

@php
    $cart = $this->cart;
@endphp

<div class="space-y-4" aria-label="Checkout pesanan">
    @error('checkout')
        <div
            role="alert"
            class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300"
        >
            {{ $message }}
        </div>
    @enderror

    @if ($cart->isEmpty())
        <div class="rounded-xl border border-slate-200 bg-white p-8 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
            <x-empty-state
                title="Tidak Ada Item untuk Checkout"
                description="Keranjang belanja Anda masih kosong. Tambahkan produk grosir terlebih dahulu sebelum melakukan checkout."
            >
                <x-slot:action>
                    <a href="{{ route('catalog.index') }}" wire:navigate>
                        <x-button variant="primary">Jelajahi Katalog Grosir</x-button>
                    </a>
                </x-slot:action>
            </x-empty-state>
        </div>
    @else
        <form wire:submit="placeOrder" class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <!-- Kolom Kiri: Alamat Pengiriman & Rincian Sub-Order per Toko -->
            <div class="space-y-6 lg:col-span-7">
                <!-- Kartu Alamat Pengiriman -->
                <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-4 border-b border-slate-200 pb-3 dark:border-slate-800">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                            1. Alamat Pengiriman
                        </h2>
                        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            Satu alamat pengiriman berlaku untuk seluruh toko pada pesanan ini.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <x-input
                                name="receiverName"
                                label="Nama Penerima / Toko Pembeli"
                                wire:model="receiverName"
                                placeholder="Contoh: Budi Santoso / Toko Sumber Jaya"
                                required
                            />
                            @error('receiverName')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <x-input
                                name="phone"
                                label="Nomor HP / WhatsApp Aktif"
                                wire:model="phone"
                                placeholder="081234567890"
                                required
                            />
                            @error('phone')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="addressLine" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">
                                Alamat Lengkap
                            </label>
                            <textarea
                                id="addressLine"
                                name="addressLine"
                                wire:model="addressLine"
                                rows="3"
                                required
                                placeholder="Nama jalan, nomor bangunan, RT/RW, kelurahan, kecamatan, patokan gudang/toko"
                                class="w-full rounded-md border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition-colors focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-amber-400"
                            ></textarea>
                            @error('addressLine')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <x-input
                                name="city"
                                label="Kota / Kabupaten"
                                wire:model="city"
                                placeholder="Contoh: Surabaya"
                                required
                            />
                            @error('city')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <x-input
                                name="postalCode"
                                label="Kode Pos"
                                wire:model="postalCode"
                                placeholder="Contoh: 60111"
                                required
                            />
                            @error('postalCode')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="sm:col-span-2">
                            <label for="notes" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-200">
                                Catatan Pengiriman (Opsional)
                            </label>
                            <textarea
                                id="notes"
                                name="notes"
                                wire:model="notes"
                                rows="2"
                                placeholder="Contoh: Jam terima barang 08.00–16.00, hubungi sebelum bongkar muat."
                                class="w-full rounded-md border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 shadow-2xs transition-colors focus:border-amber-500 focus:outline-none focus:ring-2 focus:ring-amber-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder-slate-500 dark:focus:border-amber-400"
                            ></textarea>
                            @error('notes')
                                <p class="mt-1 text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </section>

                <!-- Kartu Review Item per Toko (Calon Sub-Order) -->
                <section class="space-y-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                            2. Rincian Pesanan per Toko ({{ $cart->storeCount() }} Sub-Order)
                        </h2>
                        <a href="{{ route('cart.index') }}" class="text-xs font-bold text-amber-700 hover:underline dark:text-amber-400" wire:navigate>
                            Ubah di Keranjang
                        </a>
                    </div>

                    @foreach ($cart->storeGroups as $group)
                        <div
                            wire:key="checkout-store-{{ $group->storeId }}"
                            class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-950/60">
                                <div class="flex items-center gap-2">
                                    <span class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                                    <span class="text-sm font-extrabold text-slate-900 dark:text-slate-100">{{ $group->storeName }}</span>
                                </div>
                                <span class="font-mono text-xs font-semibold text-slate-600 dark:text-slate-400">
                                    @if ($group->hasShippingRate())
                                        {{ number_format($group->totalWeightGram, 0, ',', '.') }} g ({{ $group->billableKg }} kg &times; Rp {{ number_format((int) $group->ratePerKg, 0, ',', '.') }})
                                    @else
                                        <span class="text-rose-600">Tarif ongkir belum diatur</span>
                                    @endif
                                </span>
                            </div>

                            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                                @foreach ($group->lines as $line)
                                    <li
                                        wire:key="checkout-line-{{ $line->productId }}"
                                        @class([
                                            'flex items-start justify-between gap-4 px-5 py-3.5 text-sm',
                                            'bg-rose-50/50 dark:bg-rose-950/20' => ! $line->available,
                                        ])
                                    >
                                        <div class="min-w-0 space-y-1">
                                            <p class="font-bold text-slate-900 dark:text-slate-100">{{ $line->productName }}</p>
                                            <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-400">
                                                <span class="font-mono font-semibold">
                                                    {{ $line->quantity }} {{ $line->salesUnit }} &times; Rp {{ number_format($line->unitPrice, 0, ',', '.') }}
                                                </span>
                                                @if ($line->isWholesale())
                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-extrabold text-amber-900 dark:bg-amber-950/70 dark:text-amber-300">
                                                        Grosir &ge; {{ $line->appliedMinQty }}
                                                    </span>
                                                @endif
                                            </div>
                                            @if (! $line->available)
                                                <p class="text-xs font-semibold text-rose-600 dark:text-rose-400">
                                                    Item bermasalah (stok/ketersediaan/ongkir). Perbarui di keranjang.
                                                </p>
                                            @endif
                                        </div>
                                        <div class="shrink-0 font-mono text-sm font-black text-slate-950 dark:text-slate-100">
                                            @if ($line->available)
                                                Rp {{ number_format($line->lineTotal, 0, ',', '.') }}
                                            @else
                                                <span class="text-xs text-rose-600">&mdash;</span>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 bg-slate-50/70 px-5 py-3 text-xs dark:border-slate-800 dark:bg-slate-950/40">
                                <span class="text-slate-600 dark:text-slate-400">
                                    Subtotal: <strong class="font-mono text-slate-800 dark:text-slate-200">Rp {{ number_format($group->subtotal, 0, ',', '.') }}</strong>
                                    &middot; Ongkir: <strong class="font-mono text-slate-800 dark:text-slate-200">Rp {{ number_format($group->shippingFee, 0, ',', '.') }}</strong>
                                </span>
                                <span class="font-bold text-slate-800 dark:text-slate-100">
                                    Total Toko: <span class="font-mono font-black">Rp {{ number_format($group->total(), 0, ',', '.') }}</span>
                                </span>
                            </div>
                        </div>
                    @endforeach
                </section>
            </div>

            <!-- Kolom Kanan: Ringkasan Tagihan & Konfirmasi -->
            <aside class="lg:col-span-5">
                <div class="sticky top-20 space-y-4 rounded-xl border border-slate-200 bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-100">
                        Ringkasan Pembayaran
                    </h2>

                    <dl class="space-y-2.5 border-y border-slate-200 py-4 text-xs dark:border-slate-800">
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Jumlah Sub-Order</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                {{ $cart->storeCount() }} toko &middot; {{ $cart->totalQuantity }} unit
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Subtotal Produk</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format($cart->subtotal, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Total Ongkir ({{ $cart->storeCount() }} toko)</dt>
                            <dd class="font-mono font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ number_format($cart->shippingTotal, 0, ',', '.') }}
                            </dd>
                        </div>
                    </dl>

                    <div class="flex items-baseline justify-between">
                        <span class="text-sm font-bold text-slate-800 dark:text-slate-100">Grand Total Tagihan</span>
                        <span class="font-mono text-2xl font-black text-slate-950 dark:text-white">
                            Rp {{ number_format($cart->grandTotal(), 0, ',', '.') }}
                        </span>
                    </div>

                    <div class="rounded-lg border border-amber-200 bg-amber-50/80 px-3.5 py-2.5 text-[11px] leading-relaxed text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                        <strong class="font-extrabold">Catatan Transaksi:</strong> Harga grosir, ongkir per berat, dan stok akan dikunci secara atomik saat Anda menekan tombol buat pesanan. Pembayaran dilakukan sekaligus via QRIS untuk seluruh toko.
                    </div>

                    @if ($cart->hasBlockingIssues)
                        <p class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                            Ada item bermasalah di keranjang. Silakan kembali ke keranjang untuk memperbaikinya terlebih dahulu.
                        </p>
                    @endif

                    <div class="space-y-2 pt-1">
                        <x-button
                            type="submit"
                            variant="primary"
                            class="w-full"
                            data-test="place-order-button"
                            wire:loading.attr="disabled"
                            :disabled="! $cart->isOrderable()"
                        >
                            <span wire:loading.remove wire:target="placeOrder">Buat Pesanan Sekarang</span>
                            <span wire:loading wire:target="placeOrder">Memproses Pesanan...</span>
                        </x-button>

                        <a
                            href="{{ route('cart.index') }}"
                            wire:navigate
                            class="flex min-h-10 w-full items-center justify-center rounded-md border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                        >
                            &larr; Kembali ke Keranjang
                        </a>
                    </div>
                </div>
            </aside>
        </form>
    @endif
</div>
