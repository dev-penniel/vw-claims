@props(['status'])

@php
    $status = $status instanceof \App\Enums\ClaimStatus ? $status : \App\Enums\ClaimStatus::from($status);

    $classes = match ($status->tone()) {
        'blue' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
        'amber' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'orange' => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'red' => 'bg-red-50 text-red-700 ring-red-600/20',
        'green' => 'bg-green-50 text-green-700 ring-green-600/20',
        default => 'bg-neutral-100 text-neutral-600 ring-neutral-500/20',
    };

    $dot = match ($status->tone()) {
        'blue' => 'bg-blue-500',
        'amber' => 'bg-amber-500',
        'orange' => 'bg-orange-500',
        'emerald' => 'bg-emerald-500',
        'red' => 'bg-red-500',
        'green' => 'bg-green-500',
        default => 'bg-neutral-400',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset '.$classes]) }}>
    <span class="size-1.5 rounded-full {{ $dot }}"></span>
    {{ $status->label() }}
</span>
