@props(['cents' => 0, 'class' => ''])

<span {{ $attributes->merge(['class' => $class]) }}>{{ \App\Support\Money::format($cents) }}</span>
