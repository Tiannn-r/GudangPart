@props([
    'title',
    'subtitle' => null,
    'tone' => 'brand', // brand | info | success | neutral
])

@php
    $tileClasses = match ($tone) {
        'info' => 'bg-info-50 text-info-700',
        'success' => 'bg-success-50 text-success-700',
        'neutral' => 'bg-surface-muted text-ink-secondary',
        default => 'bg-brand-50 text-brand-600',
    };
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    @if (isset($icon))
        <div class="grid h-10 w-10 shrink-0 place-content-center rounded-control {{ $tileClasses }}" aria-hidden="true">
            {{ $icon }}
        </div>
    @endif
    <div>
        <h2 class="text-section-title text-ink-primary">{{ $title }}</h2>
        @if ($subtitle)
            <p class="text-caption text-ink-secondary">{{ $subtitle }}</p>
        @endif
    </div>
</div>
