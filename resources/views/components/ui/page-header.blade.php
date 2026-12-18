@props([
    'title',
    'description' => null,
    'breadcrumbs' => [],
])

<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
    <div class="min-w-0">
        @if (count($breadcrumbs))
            <nav aria-label="Breadcrumb" class="mb-2 flex items-center gap-1.5 text-xs text-neutral-500">
                @foreach ($breadcrumbs as $index => $crumb)
                    @if ($index > 0)
                        <x-ui.icon name="chevron-right" class="size-3 text-neutral-400" />
                    @endif

                    @if (! empty($crumb['url']) && $index < count($breadcrumbs) - 1)
                        <a href="{{ $crumb['url'] }}" wire:navigate class="rounded px-0.5 transition hover:text-neutral-900">{{ $crumb['label'] }}</a>
                    @else
                        <span class="{{ $index === count($breadcrumbs) - 1 ? 'font-medium text-neutral-700' : '' }}">{{ $crumb['label'] }}</span>
                    @endif
                @endforeach
            </nav>
        @endif

        <h1 class="text-2xl font-semibold tracking-tight text-neutral-900">{{ $title }}</h1>

        @if ($description)
            <p class="mt-1 max-w-3xl text-sm leading-6 text-neutral-500">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
