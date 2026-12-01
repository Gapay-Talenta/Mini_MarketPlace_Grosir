@props(['status' => 'default'])

@php
    $map = [
        'active' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/60 dark:text-emerald-300 dark:ring-emerald-500/30',
        'pending' => 'bg-amber-50 text-amber-800 ring-1 ring-inset ring-amber-600/25 dark:bg-amber-950/60 dark:text-amber-300 dark:ring-amber-500/30',
        'suspended' => 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-600/20 dark:bg-rose-950/60 dark:text-rose-300 dark:ring-rose-500/30',
        'sky' => 'bg-sky-50 text-sky-700 ring-1 ring-inset ring-sky-600/20 dark:bg-sky-950/60 dark:text-sky-300 dark:ring-sky-500/30',
        'default' => 'bg-slate-100 text-slate-700 ring-1 ring-inset ring-slate-500/15 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-600/30',
    ];
    $dotMap = [
        'active' => 'bg-emerald-500',
        'pending' => 'bg-amber-500',
        'suspended' => 'bg-rose-500',
        'sky' => 'bg-sky-500',
        'default' => 'bg-slate-400',
    ];
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold tracking-tight', $map[$status] ?? $map['default']]) }}>
    <span class="h-1.5 w-1.5 rounded-full {{ $dotMap[$status] ?? $dotMap['default'] }}" aria-hidden="true"></span>
    {{ $slot }}
</span>
