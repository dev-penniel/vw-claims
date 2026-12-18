@props([
    'initials',
    'name' => null,
    'size' => 'md',
])

@php
    $classes = match ($size) {
        'sm' => 'size-8 text-xs',
        'lg' => 'size-12 text-base',
        default => 'size-9 text-sm',
    };
@endphp

<span
    @if ($name) title="{{ $name }}" @endif
    {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full bg-neutral-900 font-medium tracking-wide text-white '.$classes]) }}
>
    {{ $initials }}
</span>
