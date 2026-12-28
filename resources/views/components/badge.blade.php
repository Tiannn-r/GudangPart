@props([
    'kind' => 'neutral', // neutral | stage | marker | status
    'value' => '',       // stage/marker/status key
    'dot' => false,
])

@php
    $classes = match ($kind) {
        'stage' => match ($value) {
            'Tersedia' => 'border-stage-tersedia-border bg-stage-tersedia-bg text-stage-tersedia-text',
            'Di Tray' => 'border-stage-ditray-border bg-stage-ditray-bg text-stage-ditray-text',
            'Dirakit' => 'border-stage-dirakit-border bg-stage-dirakit-bg text-stage-dirakit-text',
            'TF1' => 'border-stage-tf1-border bg-stage-tf1-bg text-stage-tf1-text',
            'TF2' => 'border-stage-tf2-border bg-stage-tf2-bg text-stage-tf2-text',
            'Receipts' => 'border-stage-receipts-border bg-stage-receipts-bg text-stage-receipts-text',
            'Siap Kirim' => 'border-stage-siapkirim-border bg-stage-siapkirim-bg text-stage-siapkirim-text',
            'Dikirim' => 'border-stage-dikirim-border bg-stage-dikirim-bg text-stage-dikirim-text',
            default => 'border-border-hairline bg-surface-muted text-ink-secondary',
        },
        'marker' => match ($value) {
            'Hold' => 'border-marker-hold-border bg-marker-hold-bg text-marker-hold-text',
            'Declined' => 'border-marker-declined-border bg-marker-declined-bg text-marker-declined-text',
            'Rework' => 'border-marker-rework-border bg-marker-rework-bg text-marker-rework-text',
            'Scrap' => 'border-marker-scrap-border bg-marker-scrap-bg text-marker-scrap-text',
            default => 'border-border-hairline bg-surface-muted text-ink-secondary',
        },
        'status' => match ($value) {
            'success' => 'border-success-200 bg-success-50 text-success-700',
            'warning' => 'border-warning-200 bg-warning-50 text-warning-700',
            'danger' => 'border-danger-200 bg-danger-50 text-danger-700',
            'info' => 'border-info-200 bg-info-50 text-info-700',
            default => 'border-border-hairline bg-surface-muted text-ink-secondary',
        },
        default => 'border-border-hairline bg-surface-muted text-ink-secondary',
    };

    $dotColor = match ($value) {
        'Tersedia' => 'bg-stage-tersedia-dot',
        'Di Tray' => 'bg-stage-ditray-dot',
        'Dirakit' => 'bg-stage-dirakit-dot',
        'TF1' => 'bg-stage-tf1-dot',
        'TF2' => 'bg-stage-tf2-dot',
        'Receipts' => 'bg-stage-receipts-dot',
        'Siap Kirim' => 'bg-stage-siapkirim-dot',
        'Dikirim' => 'bg-stage-dikirim-dot',
        'Hold' => 'bg-warning-600',
        'Declined' => 'bg-marker-declined-text',
        'Rework' => 'bg-marker-rework-text',
        'Scrap' => 'bg-marker-scrap-text',
        'success' => 'bg-success-600',
        'danger' => 'bg-danger-600',
        default => 'bg-ink-muted',
    };
@endphp

<span {{ $attributes->merge([
    'class' => "inline-flex items-center gap-1.5 rounded-pill border px-2.5 py-0.5 text-caption font-medium $classes"
]) }}>
    @if ($dot)
        <span class="h-2 w-2 shrink-0 rounded-full {{ $dotColor }}" aria-hidden="true"></span>
    @endif
    {{ $slot->isNotEmpty() ? $slot : $value }}
</span>
