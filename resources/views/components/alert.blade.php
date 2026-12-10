@props([
    'variant' => 'info', // success | warning | error | info
])

@php
    $classes = match ($variant) {
        'success' => 'border-success-200 bg-success-50 text-success-700',
        'warning' => 'border-warning-200 bg-warning-50 text-warning-700',
        'error' => 'border-danger-200 bg-danger-50 text-danger-700',
        default => 'border-info-200 bg-info-50 text-info-700',
    };
@endphp

<div {{ $attributes->merge(['class' => "flex items-start gap-2.5 rounded-control border px-4 py-3 text-body $classes"]) }} role="alert">
    <span class="mt-0.5 shrink-0" aria-hidden="true">
        @if ($variant === 'success')
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
        @elseif ($variant === 'warning')
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
            </svg>
        @elseif ($variant === 'error')
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
        @else
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
            </svg>
        @endif
    </span>
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
