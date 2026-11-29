@props([
    'status',
])

@if ($status)
    <div {{ $attributes->merge(['class' => 'flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-700 dark:border-emerald-800/70 dark:bg-emerald-950/60 dark:text-emerald-300']) }} role="status">
        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
            <polyline points="20 6 9 17 4 12" />
        </svg>
        <span>{{ $status }}</span>
    </div>
@endif
