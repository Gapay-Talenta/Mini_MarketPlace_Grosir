@props(['size' => 'md'])

@php
    $sizes = [
        'sm' => 'h-5 w-5',
        'md' => 'h-6 w-6',
        'lg' => 'h-8 w-8',
    ];
@endphp

<svg
    viewBox="0 0 28 28"
    fill="none"
    aria-hidden="true"
    {{ $attributes->class([$sizes[$size] ?? $sizes['md'], 'shrink-0']) }}
>
    <rect width="28" height="28" rx="6" fill="#F59E0B" />
    <path d="M6 10.5L14 6L22 10.5V17.5L14 22L6 17.5V10.5Z" stroke="#0B1120" stroke-width="2" stroke-linejoin="round" />
    <path d="M6 10.5L14 15L22 10.5M14 15V22" stroke="#0B1120" stroke-width="2" stroke-linejoin="round" />
</svg>
