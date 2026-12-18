@props([
    'series' => [],
    'height' => 180,
])

@php
    $max = max(1, collect($series)->max('value') ?? 1);
    $labels = collect($series)->pluck('label')->all();
@endphp

<div>
    <div class="flex items-end gap-2 sm:gap-3" style="height: {{ $height }}px">
        @foreach ($series as $point)
            @php
                $barHeight = max(4, round(($point['value'] / $max) * 100));
                $isLast = $loop->last;
            @endphp

            <div class="group flex h-full flex-1 flex-col items-center justify-end gap-2">
                <div class="relative flex w-full flex-1 items-end">
                    <div
                        class="w-full rounded-t-md transition-colors {{ $isLast ? 'bg-neutral-900' : 'bg-neutral-200 group-hover:bg-neutral-300' }}"
                        style="height: {{ $barHeight }}%"
                        title="{{ $point['label'] }}: {{ $point['display'] ?? $point['value'] }}"
                    ></div>
                </div>
                <span class="text-[11px] text-neutral-500">{{ $point['label'] }}</span>
            </div>
        @endforeach
    </div>
</div>
