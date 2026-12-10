@props([
    'hover' => false,
    'padding' => 'default', // default (p-5 sm:p-6) | none
])

@php
    $padClass = $padding === 'none' ? '' : 'p-5 sm:p-6';
    $hoverClass = $hover ? 'card-lift' : '';
@endphp

<div {{ $attributes->merge([
    'class' => "rounded-card border border-border-hairline bg-surface-card shadow-soft $padClass $hoverClass"
]) }}>
    {{ $slot }}
</div>
