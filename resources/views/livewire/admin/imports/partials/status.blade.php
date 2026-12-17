@php
    $statusVariant = match ($status) {
        'completed' => 'success',
        'previewed' => 'info',
        'failed' => 'danger',
        'previewing', 'running', 'rolling_back' => 'warning',
        default => 'muted',
    };
@endphp
<x-ag.badge :variant="$statusVariant">{{ __('imports.statuses.'.$status) }}</x-ag.badge>
