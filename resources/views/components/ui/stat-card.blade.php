@props([
    'label',
    'value',
    'hint' => null,
    'icon' => 'wallet',
    'tone' => 'neutral',
    'trend' => null,
])

@php
    $iconClasses = match ($tone) {
        'blue' => 'bg-blue-50 text-blue-600',
        'amber' => 'bg-amber-50 text-amber-600',
        'emerald' => 'bg-emerald-50 text-emerald-600',
        'red' => 'bg-red-50 text-red-600',
        'orange' => 'bg-orange-50 text-orange-600',
        default => 'bg-neutral-100 text-neutral-600',
    };
@endphp

<div class="rounded-xl border border-neutral-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-3">
        <p class="text-sm font-medium text-neutral-500">{{ $label }}</p>
        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg {{ $iconClasses }}">
            <x-ui.icon :name="$icon" class="size-[18px]" />
        </span>
    </div>

    <p class="mt-3 text-2xl font-semibold tracking-tight text-neutral-900">{{ $value }}</p>

    <div class="mt-1.5 flex items-center gap-2">
        @if ($trend)
            <span class="text-xs font-medium text-neutral-600">{{ $trend }}</span>
        @endif

        @if ($hint)
            <span class="text-xs text-neutral-500">{{ $hint }}</span>
        @endif
    </div>
</div>
