@props([
    'label',
    'value',
    'hint' => null,
    'accent' => 'slate',
    'badge' => null,
    'badgeTone' => 'neutral',
])

@php
    $dotColor = match ($accent) {
        'emerald' => 'bg-emerald-600/80 dark:bg-emerald-400/80',
        'amber' => 'bg-amber-600/80 dark:bg-amber-400/80',
        'rose' => 'bg-rose-600/80 dark:bg-rose-400/80',
        'sky' => 'bg-sky-700/80 dark:bg-sky-400/80',
        default => 'bg-slate-400 dark:bg-slate-500',
    };

    $badgeClasses = match ($badgeTone) {
        'positive' => 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/70 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-800/60',
        'negative' => 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/70 dark:bg-rose-950/40 dark:text-rose-300 dark:ring-rose-800/60',
        'warning' => 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/70 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800/60',
        default => 'bg-slate-100 text-slate-600 ring-1 ring-slate-200/70 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700/70',
    };
@endphp

<article {{ $attributes->merge(['class' => 'group relative rounded-xl border border-slate-200/90 bg-white p-5 shadow-xs transition-colors hover:border-slate-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-700']) }}>
    <div class="flex items-center justify-between gap-2">
        <div class="flex min-w-0 items-center gap-2">
            <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColor }}"></span>
            <p class="truncate text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $label }}</p>
        </div>
        @if ($badge)
            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $badgeClasses }}">{{ $badge }}</span>
        @endif
    </div>

    <p class="mt-3 text-2xl font-bold tracking-tight text-slate-900 tabular-nums dark:text-white">{{ $value }}</p>

    @if ($hint)
        <p class="mt-2 truncate text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
</article>
