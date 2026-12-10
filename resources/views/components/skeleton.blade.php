@props([
    'rows' => 4,
])

<div {{ $attributes->merge(['class' => 'space-y-3']) }} aria-hidden="true">
    @for ($i = 0; $i < $rows; $i++)
        <div class="h-10 w-full animate-pulse rounded-control bg-surface-muted"></div>
    @endfor
</div>
