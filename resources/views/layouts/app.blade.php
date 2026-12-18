<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body
        class="min-h-screen bg-neutral-50 text-neutral-900 antialiased"
        x-data="{ sidebarOpen: false }"
    >
        <div class="min-h-screen lg:grid lg:grid-cols-[260px_minmax(0,1fr)]">
            @include('layouts.partials.sidebar')

            <div
                x-show="sidebarOpen"
                x-cloak
                x-transition.opacity
                @click="sidebarOpen = false"
                class="fixed inset-0 z-40 bg-neutral-900/30 backdrop-blur-sm lg:hidden"
            ></div>

            <div class="flex min-h-screen min-w-0 flex-col">
                <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-neutral-200 bg-white/85 px-4 backdrop-blur md:px-6 lg:px-8">
                    <button
                        type="button"
                        @click="sidebarOpen = true"
                        class="rounded-lg p-2 text-neutral-500 transition hover:bg-neutral-100 hover:text-neutral-900 lg:hidden"
                        aria-label="Open navigation"
                    >
                        <x-ui.icon name="menu" class="size-5" />
                    </button>

                    <div class="hidden min-w-0 items-center gap-2 text-sm text-neutral-500 sm:flex">
                        <span class="font-medium text-neutral-700">{{ auth()->user()->isAdmin() ? 'VWSA Administration' : auth()->user()->dealership?->name }}</span>
                        <span class="text-neutral-300">/</span>
                        <span>{{ \App\Models\Setting::financialYear() }} marketing fund</span>
                    </div>

                    <div class="flex flex-1 items-center justify-end gap-1.5 sm:gap-2">
                        <form method="GET" action="{{ auth()->user()->isAdmin() ? route('admin.claims.index') : route('portal.claims.index') }}" class="hidden md:block">
                            <label class="relative block">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-neutral-400">
                                    <x-ui.icon name="search" class="size-4" />
                                </span>
                                <input
                                    type="search"
                                    name="q"
                                    value="{{ request('q') }}"
                                    placeholder="Search claims..."
                                    class="h-9 w-52 rounded-lg border border-neutral-200 bg-white pl-9 pr-3 text-sm text-neutral-900 shadow-sm outline-none transition placeholder:text-neutral-400 focus:border-neutral-400 focus:ring-2 focus:ring-neutral-900/10 xl:w-64"
                                >
                            </label>
                        </form>

                        <livewire:notification-bell />

                        <div x-data="{ open: false }" @click.outside="open = false" class="relative">
                            <button
                                type="button"
                                @click="open = ! open"
                                class="flex items-center gap-2 rounded-lg p-1 pr-2 transition hover:bg-neutral-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-neutral-900/20"
                                aria-label="Account menu"
                            >
                                <x-ui.avatar :initials="auth()->user()->initials()" :name="auth()->user()->name" size="sm" />
                                <x-ui.icon name="chevrons-up-down" class="size-3.5 text-neutral-400" />
                            </button>

                            <div
                                x-show="open"
                                x-cloak
                                x-transition
                                class="absolute right-0 z-50 mt-2 w-64 overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-lg"
                            >
                                <div class="border-b border-neutral-100 px-4 py-3">
                                    <p class="truncate text-sm font-semibold text-neutral-900">{{ auth()->user()->name }}</p>
                                    <p class="truncate text-xs text-neutral-500">{{ auth()->user()->email }}</p>
                                    <span class="mt-2 inline-flex rounded-full bg-neutral-100 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-neutral-600">
                                        {{ auth()->user()->roleLabel() }}
                                    </span>
                                </div>

                                <div class="p-1.5">
                                    <a href="{{ route('profile.edit') }}" wire:navigate class="flex items-center gap-2 rounded-md px-2.5 py-2 text-sm text-neutral-700 transition hover:bg-neutral-50">
                                        <x-ui.icon name="user" class="size-4 text-neutral-400" />
                                        Profile settings
                                    </a>

                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="flex w-full items-center gap-2 rounded-md px-2.5 py-2 text-sm text-neutral-700 transition hover:bg-neutral-50">
                                            <x-ui.icon name="log-out" class="size-4 text-neutral-400" />
                                            Log out
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </header>

                <main class="flex-1 px-4 py-6 md:px-6 lg:px-8 lg:py-8">
                    <div class="mx-auto w-full max-w-7xl">
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
