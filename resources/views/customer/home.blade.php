<x-layouts.customer :title="'Toko: '.($store ?? 'Mitra Grosir')">
    <livewire:catalog::public-catalog :locked-store-slug="$store" />
</x-layouts.customer>