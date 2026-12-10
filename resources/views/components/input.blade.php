@props([
    'size' => 'md', // md (44px) | sm (40px)
    'error' => null,
])

@php
    $heights = $size === 'sm' ? 'h-10 px-3 text-label' : 'h-11 px-3.5 text-body';
    $border = $error
        ? 'border-danger-600 focus:border-danger-600 focus:ring-danger-600/20'
        : 'border-border-strong focus:border-brand-600 focus:ring-brand-600/20';
@endphp

<input {{ $attributes->merge([
    'class' => "w-full rounded-control border bg-surface-card text-ink-primary placeholder-ink-muted transition-colors duration-150 focus:outline-none focus:ring-2 $heights $border"
]) }}>
