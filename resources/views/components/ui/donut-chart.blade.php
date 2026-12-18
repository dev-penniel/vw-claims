@props([
    'segments' => [],
    'centerLabel' => null,
    'centerValue' => null,
])

@php
    $total = max(1, collect($segments)->sum('value'));
    $cursor = 0;
    $stops = [];

    foreach ($segments as $segment) {
        $start = $cursor;
        $cursor += ($segment['value'] / $total) * 100;
        $stops[] = $segment['color'].' '.round($start, 2).'% '.round($cursor, 2).'%';
    }

    $gradient = count($stops) ? 'conic-gradient('.implode(', ', $stops).')' : 'conic-gradient(#e5e5e5 0% 100%)';
@endphp

<div class="flex flex-col items-center gap-6 sm:flex-row sm:items-center">
    <div class="relative size-40 shrink-0 rounded-full" style="background: {{ $gradient }}">
        <div class="absolute inset-[18%] flex flex-col items-center justify-center rounded-full bg-white text-center">
            <span class="text-xl font-semibold tracking-tight text-neutral-900">{{ $centerValue }}</span>
            <span class="mt-0.5 text-[11px] uppercase tracking-wide text-neutral-500">{{ $centerLabel }}</span>
        </div>
    </div>

    <div class="w-full min-w-0 space-y-2.5">
        @foreach ($segments as $segment)
            <div class="flex items-center justify-between gap-3 text-sm">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="size-2.5 shrink-0 rounded-sm" style="background: {{ $segment['color'] }}"></span>
                    <span class="truncate text-neutral-600">{{ $segment['label'] }}</span>
                </div>
                <span class="shrink-0 text-xs font-medium text-neutral-900">{{ $segment['display'] ?? $segment['value'] }}</span>
            </div>
        @endforeach
    </div>
</div>
