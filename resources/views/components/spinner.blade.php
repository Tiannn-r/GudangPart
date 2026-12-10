@props([
    'size' => 'sm', // sm (16px) | md (20px)
])

@php
    $dim = $size === 'md' ? 'h-5 w-5' : 'h-4 w-4';
@endphp

<svg {{ $attributes->merge(['class' => "$dim animate-spin"]) }} viewBox="0 0 24 24" fill="none" aria-hidden="true">
    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2.5" />
    <path class="opacity-85" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V2.5A9.5 9.5 0 0 0 2.5 12H4Z" />
</svg>
