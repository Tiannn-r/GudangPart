@props([
    'variant' => 'primary', // primary | secondary | danger | ghost
    'size' => 'md',         // md (44px) | sm (40px)
    'href' => null,
    'type' => 'button',
])

@php
    $base = 'inline-flex cursor-pointer items-center justify-center gap-2 rounded-pill font-medium transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50';

    $sizes = match ($size) {
        'sm' => 'h-10 px-4 text-label',
        default => 'h-11 px-5 text-body font-medium',
    };

    $variants = match ($variant) {
        'secondary' => 'border border-border-hairline bg-surface-card text-ink-primary hover:bg-surface-muted hover:border-border-strong',
        'danger' => 'border border-danger-200 bg-surface-card text-danger-700 hover:bg-danger-50',
        'ghost' => 'text-ink-secondary hover:bg-surface-muted hover:text-ink-primary',
        default => 'bg-brand-600 text-white hover:bg-brand-700 shadow-soft',
    };

    $classes = trim("$base $sizes $variants");
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        {{ $slot }}
    </button>
@endif
