@props([
    'size' => 'md', // md (44px) | sm (40px)
])

@php
    $heights = $size === 'sm' ? 'h-10 pl-10 pr-4 text-label' : 'h-11 pl-11 pr-4 text-body';
@endphp

<div class="relative w-full">
    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-ink-muted" aria-hidden="true">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <circle cx="11" cy="11" r="7" />
            <path stroke-linecap="round" stroke-linejoin="round" d="m20 20-3.5-3.5" />
        </svg>
    </span>
    <input type="text" {{ $attributes->merge([
        'class' => "w-full rounded-pill border border-border-strong bg-surface-card text-ink-primary placeholder-ink-muted transition-colors duration-150 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 $heights"
    ]) }}>
</div>
