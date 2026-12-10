@props([
    'active' => false,
    'variant' => 'topnav', // topnav | sidebar
    'href' => '#',
])

@php
    $classes = match ($variant) {
        'sidebar' => $active
            ? 'bg-brand-600 text-white shadow-soft'
            : 'text-ink-secondary hover:bg-surface-muted hover:text-ink-primary',
        default => $active
            ? 'bg-brand-50 text-brand-700'
            : 'text-ink-secondary hover:bg-surface-muted hover:text-ink-primary',
    };
@endphp

<a href="{{ $href }}" {{ $attributes->merge([
    'class' => "inline-flex items-center gap-2.5 rounded-pill px-4 py-2 text-label transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 $classes"
]) }}>
    {{ $slot }}
</a>
