<?php

use App\Models\ActivityCategory;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Settings')] class extends Component {
    public array $form = [
        'organisation_name' => '',
        'programme_name' => '',
        'financial_year' => '',
        'default_annual_budget' => '',
        'max_claim' => '',
        'submission_window_days' => '',
        'low_budget_warning_percentage' => '',
    ];

    public function mount(): void
    {
        $this->loadSettings();
    }

    #[Computed]
    public function stats(): array
    {
        return [
            'dealerships' => Dealership::query()->count(),
            'active_dealerships' => Dealership::query()->where('is_active', true)->count(),
            'claims' => Claim::query()->count(),
            'categories' => ActivityCategory::query()->count(),
            'users' => User::query()->count(),
            'admins' => User::query()->where('role', User::ROLE_ADMIN)->count(),
            'database' => DB::connection()->getDatabaseName(),
        ];
    }

    #[Computed]
    public function demoAccounts()
    {
        return User::query()
            ->with('dealership')
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'form.organisation_name' => ['required', 'string', 'max:120'],
            'form.programme_name' => ['required', 'string', 'max:120'],
            'form.financial_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'form.default_annual_budget' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'form.max_claim' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'form.submission_window_days' => ['required', 'integer', 'min:1', 'max:365'],
            'form.low_budget_warning_percentage' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        Setting::set('organisation_name', $validated['form']['organisation_name']);
        Setting::set('programme_name', $validated['form']['programme_name']);
        Setting::set('financial_year', (int) $validated['form']['financial_year']);
        Setting::set('default_annual_budget_cents', Money::toCents($validated['form']['default_annual_budget']));
        Setting::set('max_claim_cents', Money::toCents($validated['form']['max_claim']));
        Setting::set('submission_window_days', (int) $validated['form']['submission_window_days']);
        Setting::set('low_budget_warning_percentage', (int) $validated['form']['low_budget_warning_percentage']);

        unset($this->stats);
        $this->loadSettings();

        Flux::toast(variant: 'success', text: 'Programme settings saved.');
    }

    public function resetDefaults(): void
    {
        $defaults = Setting::defaults();

        foreach ($defaults as $key => $value) {
            Setting::set($key, $value);
        }

        $this->loadSettings();
        unset($this->stats);

        Flux::toast(variant: 'success', text: 'Programme settings restored to the seeded defaults.');
    }

    private function loadSettings(): void
    {
        $this->form = [
            'organisation_name' => (string) Setting::get('organisation_name'),
            'programme_name' => (string) Setting::get('programme_name'),
            'financial_year' => (string) Setting::financialYear(),
            'default_annual_budget' => (string) Money::toRand(Setting::int('default_annual_budget_cents', 10_000_000)),
            'max_claim' => (string) Money::toRand(Setting::int('max_claim_cents', 15_000_000)),
            'submission_window_days' => (string) Setting::int('submission_window_days', 45),
            'low_budget_warning_percentage' => (string) Setting::int('low_budget_warning_percentage', 80),
        ];
    }
}; ?>

<div class="mx-auto max-w-6xl">
    <x-ui.page-header
        title="Settings"
        description="Configure the marketing fund programme, financial year defaults and the rules applied to new claims."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Settings']]"
    >
        <x-slot:actions>
            <button type="button" wire:click="resetDefaults" wire:confirm="Restore all programme settings to the seeded defaults?" class="btn-secondary">
                <x-ui.icon name="refresh-cw" class="size-4" />
                Restore defaults
            </button>
            <button type="button" wire:click="save" class="btn-primary" wire:loading.attr="disabled" wire:target="save">
                <x-ui.icon name="check" class="size-4" />
                Save changes
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <form wire:submit="save" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-5">
            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="settings" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Programme details</h2>
                            <p class="section-subtitle">Branding and the active programme year.</p>
                        </div>
                    </div>
                </div>

                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Organisation name <span class="text-red-500">*</span></label>
                        <input type="text" wire:model="form.organisation_name" class="input">
                        @error('form.organisation_name') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="label">Programme name <span class="text-red-500">*</span></label>
                        <input type="text" wire:model="form.programme_name" class="input">
                        @error('form.programme_name') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="label">Financial year <span class="text-red-500">*</span></label>
                        <input type="number" wire:model="form.financial_year" min="2020" max="2100" class="input">
                        @error('form.financial_year') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Budgets, dashboards and reporting default to this year.</p>
                    </div>

                    <div>
                        <label class="label">Submission window (days) <span class="text-red-500">*</span></label>
                        <input type="number" wire:model="form.submission_window_days" min="1" max="365" class="input">
                        @error('form.submission_window_days') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Default deadline applied to new activity categories.</p>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="wallet" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Financial defaults</h2>
                            <p class="section-subtitle">Applied to new allocations and claims.</p>
                        </div>
                    </div>
                </div>

                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Default annual allocation (ZAR) <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                            <input type="number" step="0.01" min="0" wire:model="form.default_annual_budget" class="input pl-8">
                        </div>
                        @error('form.default_annual_budget') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Used when applying missing allocations to dealerships.</p>
                    </div>

                    <div>
                        <label class="label">Maximum claim value (ZAR) <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                            <input type="number" step="0.01" min="1" wire:model="form.max_claim" class="input pl-8">
                        </div>
                        @error('form.max_claim') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Claims above this value are rejected during validation.</p>
                    </div>

                    <div>
                        <label class="label">Low budget warning (%)</label>
                        <input type="number" min="1" max="100" wire:model="form.low_budget_warning_percentage" class="input">
                        @error('form.low_budget_warning_percentage') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Threshold used to flag dealerships approaching their allocation limit.</p>
                    </div>

                    <div class="rounded-lg border border-neutral-200 bg-neutral-50 p-4 text-xs leading-5 text-neutral-500">
                        <div class="flex items-start gap-2">
                            <x-ui.icon name="info" class="mt-0.5 size-4 shrink-0 text-neutral-400" />
                            <p>Reimbursement percentages, document requirements and category-specific deadlines are managed under <a href="{{ route('admin.categories.index') }}" wire:navigate class="font-medium text-neutral-700 underline underline-offset-2">Activity categories</a>.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="users" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Portal accounts</h2>
                            <p class="section-subtitle">Demo credentials available in this environment.</p>
                        </div>
                    </div>
                    <span class="rounded-full border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-600">{{ $this->stats['users'] }} users</span>
                </div>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Role</th>
                                <th>Dealership</th>
                                <th>Last sign in</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->demoAccounts->take(8) as $account)
                                <tr wire:key="account-{{ $account->id }}">
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            <x-ui.avatar :initials="$account->initials()" :name="$account->name" size="sm" />
                                            <div class="min-w-0">
                                                <div class="truncate font-medium text-neutral-900">{{ $account->name }}</div>
                                                <div class="truncate text-xs text-neutral-400">{{ $account->email }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="inline-flex rounded-full bg-neutral-100 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-neutral-600">{{ $account->roleLabel() }}</span>
                                    </td>
                                    <td class="text-xs text-neutral-500">{{ $account->dealership?->name ?? 'VWSA' }}</td>
                                    <td class="whitespace-nowrap text-xs text-neutral-500">{{ $account->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-neutral-200 px-5 py-3 text-xs text-neutral-500">
                    Demo password for all seeded accounts: <span class="font-medium text-neutral-700">password</span>
                </div>
            </section>
        </div>

        <div class="space-y-5 lg:sticky lg:top-24">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Environment</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Laravel</span>
                        <span class="font-medium text-neutral-900">{{ app()->version() }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">PHP</span>
                        <span class="font-medium text-neutral-900">{{ PHP_VERSION }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Environment</span>
                        <span class="font-medium text-neutral-900">{{ app()->environment() }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Mailer</span>
                        <span class="font-medium text-neutral-900">{{ config('mail.default') }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Database</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['database'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-neutral-100 pt-3">
                        <span class="text-neutral-500">Storage link</span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium {{ file_exists(public_path('storage')) ? 'text-emerald-700' : 'text-amber-700' }}">
                            <span class="size-1.5 rounded-full {{ file_exists(public_path('storage')) ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                            {{ file_exists(public_path('storage')) ? 'Linked' : 'Missing' }}
                        </span>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Programme data</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Dealerships</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['dealerships'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Active dealerships</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['active_dealerships'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Activity categories</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['categories'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Claims</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['claims'] }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Administrators</span>
                        <span class="font-medium text-neutral-900">{{ $this->stats['admins'] }}</span>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Sign in as</h2>
                </div>
                <div class="p-2">
                    <div class="flex items-start gap-3 rounded-lg px-3 py-2.5">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600"><x-ui.icon name="shield-check" class="size-4" /></span>
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-neutral-900">admin@vwsa.co.za</p>
                            <p class="text-xs text-neutral-500">VWSA Administrator · password</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-lg px-3 py-2.5">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600"><x-ui.icon name="store" class="size-4" /></span>
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-neutral-900">dealer@vwsa.co.za</p>
                            <p class="text-xs text-neutral-500">Sandton Volkswagen · password</p>
                        </div>
                    </div>
                </div>
            </section>

            <button type="submit" class="btn-primary h-10 w-full" wire:loading.attr="disabled" wire:target="save">
                <x-ui.icon name="check" class="size-4" />
                Save programme settings
            </button>
        </div>
    </form>
</div>
