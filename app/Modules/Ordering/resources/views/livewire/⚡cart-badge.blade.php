<?php

use App\Models\User;
use App\Modules\Ordering\Services\CartService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Badge jumlah item keranjang di header pembeli (hanya untuk user login).
 * Diperbarui secara reaktif setiap kali event `cart-updated` dipancarkan.
 */
new class extends Component
{
    #[On('cart-updated')]
    public function refreshCount(): void
    {
        unset($this->totalQuantity);
    }

    #[Computed]
    public function totalQuantity(): int
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return 0;
        }

        return app(CartService::class)->totalQuantity($user);
    }
};
?>

<a
    href="{{ route('cart.index') }}"
    wire:navigate
    class="inline-flex items-center gap-1.5 rounded-md border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs font-bold text-slate-100 transition hover:border-amber-400 hover:text-amber-300"
    aria-label="Keranjang belanja"
>
    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
    </svg>
    <span class="hidden sm:inline">Keranjang</span>
    @if ($this->totalQuantity > 0)
        <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 font-mono text-[11px] font-black text-slate-950">
            {{ $this->totalQuantity }}
        </span>
    @endif
</a>
