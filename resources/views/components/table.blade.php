@props([
    'stickyHeader' => true,
])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-card border border-border-hairline bg-surface-card shadow-soft']) }}>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-border-hairline text-left text-body">
            @if (isset($head))
                <thead class="{{ $stickyHeader ? 'sticky top-0 z-10' : '' }} bg-surface-muted/70 text-label text-ink-secondary">
                    {{ $head }}
                </thead>
            @endif
            <tbody class="divide-y divide-border-hairline bg-surface-card">
                {{ $slot }}
            </tbody>
        </table>
    </div>
    @if (isset($footer))
        <div class="border-t border-border-hairline bg-surface-card px-4 py-3">
            {{ $footer }}
        </div>
    @endif
</div>
