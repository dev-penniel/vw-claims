@props([
    'icon' => 'inbox',
    'title',
    'description' => null,
])

<div class="flex flex-col items-center justify-center rounded-xl border border-dashed border-neutral-200 bg-neutral-50/50 px-6 py-14 text-center">
    <span class="flex size-11 items-center justify-center rounded-full border border-neutral-200 bg-white text-neutral-400 shadow-sm">
        <x-ui.icon :name="$icon" class="size-5" />
    </span>

    <h3 class="mt-4 text-sm font-semibold text-neutral-900">{{ $title }}</h3>

    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-neutral-500">{{ $description }}</p>
    @endif

    @isset($action)
        <div class="mt-5">{{ $action }}</div>
    @endisset
</div>
