<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-neutral-900 antialiased">
        <div class="grid min-h-screen lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
            <div class="relative hidden overflow-hidden bg-neutral-950 p-10 text-white lg:flex lg:flex-col xl:p-14">
                <div class="absolute inset-0 opacity-[0.06]" style="background-image: radial-gradient(circle at 1px 1px, white 1px, transparent 0); background-size: 28px 28px;"></div>

                <div class="relative z-10">
                    <x-ui.brand variant="light" />
                </div>

                <div class="relative z-10 my-auto max-w-lg py-16">
                    <p class="text-xs font-medium uppercase tracking-[0.2em] text-white/50">Volkswagen South Africa</p>
                    <h1 class="mt-4 text-4xl font-semibold leading-[1.15] tracking-tight xl:text-[2.75rem]">
                        Marketing fund claims, without the email trail.
                    </h1>
                    <p class="mt-5 text-sm leading-7 text-white/60">
                        One shared workspace for dealership marketing claims, supporting documents and VWSA funding decisions. Every action is recorded and every conversation stays with the claim.
                    </p>

                    <div class="mt-10 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-lg border border-white/10 bg-white/[0.04] p-4">
                            <x-ui.icon name="building-2" class="size-5 text-white/60" />
                            <p class="mt-3 text-sm font-medium">120 dealerships</p>
                            <p class="mt-1 text-xs leading-5 text-white/50">Annual allocations, budgets and claim history in one place.</p>
                        </div>
                        <div class="rounded-lg border border-white/10 bg-white/[0.04] p-4">
                            <x-ui.icon name="shield-check" class="size-5 text-white/60" />
                            <p class="mt-3 text-sm font-medium">Auditable workflow</p>
                            <p class="mt-1 text-xs leading-5 text-white/50">Review decisions, documents and discussion preserved.</p>
                        </div>
                    </div>
                </div>

                <div class="relative z-10 flex items-center justify-between border-t border-white/10 pt-6 text-xs text-white/40">
                    <span>Dealership Marketing Fund</span>
                    <span>Demonstration environment</span>
                </div>
            </div>

            <div class="flex min-h-screen items-center justify-center px-5 py-10 sm:px-8">
                <div class="w-full max-w-[26rem]">
                    <div class="mb-8 flex items-center justify-between lg:hidden">
                        <x-ui.brand />
                        <span class="rounded-full border border-neutral-200 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-neutral-500">Demo</span>
                    </div>

                    {{ $slot }}

                    <div class="mt-8 border-t border-neutral-200 pt-5">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-medium text-neutral-700">Demo environment</p>
                                <p class="mt-0.5 text-[11px] text-neutral-500">Data is reset for demonstration purposes.</p>
                            </div>
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700 ring-1 ring-inset ring-emerald-600/20">Live</span>
                        </div>
                    </div>
                </div>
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
