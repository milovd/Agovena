{{-- Options the customer chose for an order or invoice line (snapshot rows from options_snapshot). Redacted values are never listed. --}}
@php
    $optionRows = collect(is_array($options ?? null) ? $options : [])
        ->filter(static fn ($option): bool => is_array($option))
        ->map(static fn (array $option): array => [
            'label' => trim((string) ($option['label'] ?? $option['key'] ?? '')),
            'value' => trim((string) ($option['display'] ?? $option['value'] ?? '')),
        ])
        ->filter(static fn (array $row): bool => $row['value'] !== '' && $row['value'] !== '[REDACTED]')
        ->values();
@endphp
@if ($optionRows->isNotEmpty())
    <ul class="store-order-items__options" role="list">
        @foreach ($optionRows as $row)
            <li>{{ $row['label'] !== '' ? $row['label'].': ' : '' }}{{ $row['value'] }}</li>
        @endforeach
    </ul>
@endif
