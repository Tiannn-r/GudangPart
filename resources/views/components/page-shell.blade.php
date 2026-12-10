@props([
    'title' => null,
    'subtitle' => null,
])

<div {{ $attributes->merge(['class' => 'mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8']) }}>
    @if ($title || isset($actions))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                @if ($title)
                    <h1 class="text-page-title text-ink-primary">{{ $title }}</h1>
                @endif
                @if ($subtitle)
                    <p class="mt-1 text-body text-ink-secondary">{{ $subtitle }}</p>
                @endif
            </div>
            @if (isset($actions))
                <div class="flex flex-wrap items-center gap-2.5">
                    {{ $actions }}
                </div>
            @endif
        </div>
    @endif

    {{ $slot }}
</div>
