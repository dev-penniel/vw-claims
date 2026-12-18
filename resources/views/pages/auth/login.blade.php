<x-layouts::auth :title="__('Log in')">
    <div class="mb-7">
        <p class="text-xs font-medium uppercase tracking-[0.14em] text-neutral-400">VWSA Marketing Fund</p>
        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-neutral-900">Sign in to your workspace</h1>
        <p class="mt-1.5 text-sm text-neutral-500">Use your VWSA or dealership account to continue.</p>
    </div>

    <x-auth-session-status class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700" :status="session('status')" />

    <div x-data="{ email: '', password: '', showDemo: false }" class="space-y-5">
        <div class="rounded-lg border border-neutral-200 bg-neutral-50 p-3.5">
            <button type="button" @click="showDemo = ! showDemo" class="flex w-full items-center justify-between text-left">
                <span class="flex items-center gap-2 text-xs font-medium text-neutral-700">
                    <x-ui.icon name="sparkles" class="size-4 text-neutral-500" />
                    Demo accounts
                </span>
                <x-ui.icon name="chevron-down" class="size-4 text-neutral-400 transition" ::class="showDemo ? 'rotate-180' : ''" />
            </button>

            <div x-show="showDemo" x-cloak x-transition class="mt-3 space-y-2">
                <button type="button" @click="email = 'admin@vwsa.co.za'; password = 'password'" class="flex w-full items-center justify-between rounded-md border border-neutral-200 bg-white px-3 py-2 text-left transition hover:border-neutral-300">
                    <span>
                        <span class="block text-xs font-medium text-neutral-800">VWSA Administrator</span>
                        <span class="mt-0.5 block text-[11px] text-neutral-500">admin@vwsa.co.za</span>
                    </span>
                    <span class="text-[10px] font-medium text-neutral-500">Fill</span>
                </button>
                <button type="button" @click="email = 'dealer@vwsa.co.za'; password = 'password'" class="flex w-full items-center justify-between rounded-md border border-neutral-200 bg-white px-3 py-2 text-left transition hover:border-neutral-300">
                    <span>
                        <span class="block text-xs font-medium text-neutral-800">Dealership Representative</span>
                        <span class="mt-0.5 block text-[11px] text-neutral-500">dealer@vwsa.co.za</span>
                    </span>
                    <span class="text-[10px] font-medium text-neutral-500">Fill</span>
                </button>
                <p class="text-[11px] text-neutral-500">Password for both demo accounts: <span class="font-medium text-neutral-700">password</span></p>
            </div>
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="label">Email address</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    x-model="email"
                    required
                    autofocus
                    autocomplete="email"
                    placeholder="you@vwsa.co.za"
                    class="input h-10"
                >
                @error('email')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <div class="mb-1.5 flex items-center justify-between">
                    <label for="password" class="label !mb-0">Password</label>
                    @if (Route::has('password.request'))
                        <a href="{{ route('password.request') }}" class="text-xs font-medium text-neutral-500 transition hover:text-neutral-900">Forgot password?</a>
                    @endif
                </div>
                <input
                    id="password"
                    name="password"
                    type="password"
                    x-model="password"
                    required
                    autocomplete="current-password"
                    placeholder="Your password"
                    class="input h-10"
                >
                @error('password')
                    <p class="error">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-neutral-600">
                <input type="checkbox" name="remember" class="size-4 rounded border-neutral-300 text-neutral-900 focus:ring-neutral-900" @checked(old('remember'))>
                Keep me signed in
            </label>

            <button type="submit" class="btn-primary h-10 w-full" data-test="login-button">
                Sign in
                <x-ui.icon name="arrow-right" class="size-4" />
            </button>
        </form>
    </div>
</x-layouts::auth>
