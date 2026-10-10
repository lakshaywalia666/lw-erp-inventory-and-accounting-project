@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
$classes = match ($variant) {
    'secondary' => 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800',
    'danger' => 'bg-red-600 text-white hover:bg-red-700',
    'ghost' => 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800',
    default => 'text-white hover:brightness-95',
};
$style = $variant === 'primary' ? 'background: var(--accent)' : '';
@endphp
@if($href)
    <a href="{{ $href }}" {{ $attributes->class("inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-center text-sm font-semibold transition disabled:pointer-events-none disabled:opacity-50 $classes") }} style="{{ $style }}">{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class("inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-center text-sm font-semibold transition disabled:pointer-events-none disabled:opacity-50 $classes") }} style="{{ $style }}">{{ $slot }}</button>
@endif
