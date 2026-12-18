@props([
    'percent' => 0,
    'tone' => 'neutral',
    'showLabel' => false,
])

@php
    $percent = max(0, min(100, (float) $percent));

    $bar = match (true) {
        $percent >= 100 => 'bg-red-500',
        $percent >= 80 => 'bg-amber-500',
        $tone === 'emerald' => 'bg-emerald-500',
        default => 'bg-neutral-800',
    };
@endphp

<div>
    @if ($showLabel)
        <div class="mb-1.5 flex items-center justify-between text-xs text-neutral-500">
            <span>Budget utilisation</span>
            <span class="font-medium text-neutral-700">{{ number_format($percent, 1) }}%</span>
        </div>
    @endif

    <div class="h-2 w-full overflow-hidden rounded-full bg-neutral-100">
        <div class="h-full rounded-full transition-all {{ $bar }}" style="width: {{ $percent }}%"></div>
    </div>
</div>
