@props([
    'tone' => 'neutral',
    'icon' => 'info',
])

@php
    $classes = match ($tone) {
        'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        'danger' => 'border-red-200 bg-red-50 text-red-800',
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
        'info' => 'border-blue-200 bg-blue-50 text-blue-800',
        default => 'border-neutral-200 bg-neutral-50 text-neutral-700',
    };
@endphp

<div {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-lg border px-4 py-3 text-sm '.$classes]) }}>
    <x-ui.icon :name="$icon" class="mt-0.5 size-4 shrink-0" />
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
