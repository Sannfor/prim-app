@props([
    'status',
])

@if ($status)
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-status-done-fg']) }}>
        {{ $status }}
    </div>
@endif
