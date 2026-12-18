@props(['size' => 'md', 'variant' => 'default'])

@php
    $markSize = $size === 'sm' ? 'size-8' : 'size-10';
    $textSize = $size === 'sm' ? 'text-[10px]' : 'text-xs';
    $variantClasses = $variant === 'light'
        ? 'border-white/40 bg-white/10 text-white'
        : 'border-neutral-900 bg-white text-neutral-900';
@endphp

<span class="inline-flex items-center gap-2.5">
    <span class="flex {{ $markSize }} items-center justify-center rounded-full border-2 {{ $variantClasses }} font-bold tracking-tight">
        <span class="{{ $textSize }} leading-none">VW</span>
    </span>

    @if ($size !== 'sm')
        <span class="flex flex-col leading-tight">
            <span class="text-sm font-semibold tracking-tight {{ $variant === 'light' ? 'text-white' : 'text-neutral-900' }}">VWSA</span>
            <span class="text-[10px] uppercase tracking-[0.14em] {{ $variant === 'light' ? 'text-white/60' : 'text-neutral-500' }}">Marketing Fund</span>
        </span>
    @endif
</span>
