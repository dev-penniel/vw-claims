@php
    $user = auth()->user();
    $isAdmin = $user->isAdmin();
    $pendingCount = $isAdmin
        ? \App\Models\Claim::query()->pending()->count()
        : \App\Models\Claim::query()->forDealership((int) $user->dealership_id)->pending()->count();

    $claimsIndex = $isAdmin ? route('admin.claims.index') : route('portal.claims.index');
    $nav = $isAdmin
        ? [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'layout-dashboard', 'match' => 'admin.dashboard'],
            ['label' => 'All claims', 'route' => 'admin.claims.index', 'icon' => 'file-text', 'match' => 'admin.claims.*'],
            ['label' => 'Review queue', 'url' => $claimsIndex.'?status=pending', 'icon' => 'inbox', 'match' => 'admin.claims.index.pending', 'badge' => $pendingCount],
            ['label' => 'Dealerships', 'route' => 'admin.dealerships.index', 'icon' => 'building-2', 'match' => 'admin.dealerships.*'],
            ['label' => 'Activity categories', 'route' => 'admin.categories.index', 'icon' => 'tags', 'match' => 'admin.categories.*'],
            ['label' => 'Reports', 'route' => 'admin.reports', 'icon' => 'bar-chart-3', 'match' => 'admin.reports'],
            ['label' => 'Settings', 'route' => 'admin.settings', 'icon' => 'settings', 'match' => 'admin.settings'],
        ]
        : [
            ['label' => 'Dashboard', 'route' => 'portal.dashboard', 'icon' => 'layout-dashboard', 'match' => 'portal.dashboard'],
            ['label' => 'My claims', 'route' => 'portal.claims.index', 'icon' => 'file-text', 'match' => 'portal.claims.index'],
            ['label' => 'Submit a claim', 'route' => 'portal.claims.create', 'icon' => 'plus', 'match' => 'portal.claims.create'],
        ];
@endphp

<aside class="fixed inset-y-0 left-0 z-50 flex w-[260px] flex-col border-r border-neutral-200 bg-white transition-transform duration-200 ease-out lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
       :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
       aria-label="Sidebar navigation">
    <div class="flex h-16 items-center justify-between border-b border-neutral-200 px-5">
        <a href="{{ route($isAdmin ? 'admin.dashboard' : 'portal.dashboard') }}" wire:navigate class="rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900/20">
            <x-ui.brand />
        </a>

        <button type="button" @click="sidebarOpen = false" class="rounded-md p-1.5 text-neutral-500 hover:bg-neutral-100 lg:hidden" aria-label="Close navigation">
            <x-ui.icon name="x" class="size-5" />
        </button>
    </div>

    <div class="px-3 py-4">
        <div class="flex items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2">
            <span class="flex size-6 items-center justify-center rounded-md bg-white text-neutral-600 ring-1 ring-neutral-200">
                <x-ui.icon :name="$isAdmin ? 'shield-check' : 'store'" class="size-3.5" />
            </span>
            <div class="min-w-0">
                <p class="text-[10px] uppercase tracking-wide text-neutral-500">{{ $isAdmin ? 'Administration' : 'Dealership' }}</p>
                <p class="truncate text-xs font-medium text-neutral-800">{{ $isAdmin ? 'VWSA portal' : $user->dealership?->name }}</p>
            </div>
        </div>
    </div>

    <nav class="flex-1 overflow-y-auto px-3 pb-4">
        <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-neutral-400">{{ $isAdmin ? 'Workspace' : 'Marketing fund' }}</p>

        <div class="space-y-0.5">
            @foreach ($nav as $item)
                @php
                    $active = request()->routeIs($item['match']);
                    $href = $item['url'] ?? route($item['route']);
                @endphp

                <a
                    href="{{ $href }}"
                    wire:navigate
                    class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition {{ $active ? 'bg-neutral-100 text-neutral-900' : 'text-neutral-600 hover:bg-neutral-50 hover:text-neutral-900' }}"
                    @if ($active) aria-current="page" @endif
                >
                    <x-ui.icon :name="$item['icon']" class="size-[18px] {{ $active ? 'text-neutral-900' : 'text-neutral-400 group-hover:text-neutral-600' }}" />
                    <span class="flex-1 truncate">{{ $item['label'] }}</span>

                    @if (! empty($item['badge']))
                        <span class="rounded-full bg-neutral-900 px-1.5 py-0.5 text-[10px] font-semibold leading-4 text-white">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        @if (! $isAdmin)
            <div class="mt-6 rounded-lg border border-neutral-200 bg-neutral-50 p-3.5">
                <div class="flex items-center gap-2 text-xs font-medium text-neutral-700">
                    <x-ui.icon name="circle-dollar-sign" class="size-4 text-neutral-500" />
                    {{ \App\Models\Setting::financialYear() }} marketing fund
                </div>
                <p class="mt-2 text-lg font-semibold tracking-tight text-neutral-900">
                    {{ \App\Support\Money::format($user->dealership?->remainingCents(\App\Models\Setting::financialYear()) ?? 0) }}
                </p>
                <p class="text-[11px] text-neutral-500">Available after committed claims</p>
            </div>
        @endif
    </nav>

    <div class="border-t border-neutral-200 p-3">
        <div class="flex items-center gap-2.5 rounded-lg px-2 py-2">
            <x-ui.avatar :initials="$user->initials()" :name="$user->name" />

            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-neutral-900">{{ $user->name }}</p>
                <p class="truncate text-[11px] text-neutral-500">{{ $user->roleLabel() }}</p>
            </div>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="rounded-md p-1.5 text-neutral-400 transition hover:bg-neutral-100 hover:text-neutral-700" title="Log out">
                    <x-ui.icon name="log-out" class="size-4" />
                </button>
            </form>
        </div>
    </div>
</aside>
