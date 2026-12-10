@props([
    'size' => 'md',      // md (44px) | sm (40px)
    'shape' => 'control', // control (12px) | pill (full)
])

@php
    $heights = $size === 'sm' ? 'h-10 pl-3 pr-9 text-label' : 'h-11 pl-4 pr-10 text-body';
    $radius = $shape === 'pill' ? 'rounded-pill' : 'rounded-control';
@endphp

<div class="relative">
    <select {{ $attributes->merge([
        'class' => "w-full cursor-pointer appearance-none border border-border-strong bg-surface-card text-ink-primary transition-colors duration-150 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-600/20 $heights $radius"
    ]) }}>
        {{ $slot }}
    </select>
    <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-ink-muted" aria-hidden="true">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
            <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
        </svg>
    </span>
</div>
