<?php

use App\Enums\ClaimStatus;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dealership profile')] class extends Component {
    public Dealership $dealership;

    public int $year;

    public array $allocationForm = [
        'allocated' => '',
    ];

    public function mount(Dealership $dealership): void
    {
        $this->dealership = $dealership->load(['users', 'allocations']);
        $this->year = Setting::financialYear();
    }

    public function updatedYear(): void
    {
        unset($this->metrics, $this->claims);
    }

    #[Computed]
    public function metrics(): array
    {
        $claims = $this->dealership->claims()->with('category')->forYear($this->year)->get();

        return [
            'allocation' => $this->dealership->allocatedCents($this->year),
            'approved_spend' => $this->dealership->approvedExpenditureCents($this->year),
            'committed' => $this->dealership->committedExpenditureCents($this->year),
            'remaining' => $this->dealership->remainingCents($this->year),
            'reimbursed' => $this->dealership->reimbursedCents($this->year),
            'outstanding' => $this->dealership->outstandingReimbursementCents($this->year),
            'utilisation' => $this->dealership->utilisationPercentage($this->year),
            'claims' => $claims->count(),
            'pending' => $claims->filter(fn (Claim $claim) => $claim->status->isPending())->count(),
            'approved' => $claims->filter(fn (Claim $claim) => $claim->status->isApproved())->count(),
            'rejected' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Rejected)->count(),
        ];
    }

    #[Computed]
    public function claims()
    {
        return $this->dealership->claims()
            ->with('category')
            ->forYear($this->year)
            ->latest('submitted_at')
            ->get();
    }

    public function openAllocation(): void
    {
        $allocation = $this->dealership->allocations()->where('year', $this->year)->first();

        $this->allocationForm = [
            'allocated' => Money::toRand($allocation?->allocated_cents ?? Setting::int('default_annual_budget_cents', 10_000_000)),
        ];

        $this->resetValidation();
        Flux::modal('dealership-allocation')->show();
    }

    public function saveAllocation(): void
    {
        $validated = $this->validate([
            'allocationForm.allocated' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);

        BudgetAllocation::query()->updateOrCreate(
            ['dealership_id' => $this->dealership->id, 'year' => $this->year],
            [
                'allocated_cents' => Money::toCents($validated['allocationForm']['allocated']),
                'notes' => 'Annual marketing fund allocation.',
            ],
        );

        $this->dealership->refresh()->load('allocations');
        unset($this->metrics);

        Flux::modal('dealership-allocation')->close();
        Flux::toast(variant: 'success', text: $this->year.' allocation updated.');
    }

    public function closeAllocation(): void
    {
        Flux::modal('dealership-allocation')->close();
    }

    public function toggleActive(): void
    {
        $this->dealership->update(['is_active' => ! $this->dealership->is_active]);

        Flux::toast(variant: 'success', text: 'Dealership '.($this->dealership->is_active ? 'activated' : 'deactivated').'.');
    }
}; ?>

<div>
    <x-ui.page-header
        :title="$dealership->name"
        :description="$dealership->code.' · '.$dealership->city.', '.$dealership->province.' · '.$dealership->region"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Dealerships', 'url' => route('admin.dealerships.index')], ['label' => $dealership->name]]"
    >
        <x-slot:actions>
            <select wire:model.live="year" class="select w-28">
                @foreach (range((int) now()->year, (int) now()->year - 2) as $yearOption)
                    <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="openAllocation" class="btn-secondary">
                <x-ui.icon name="wallet" class="size-4" />
                Manage budget
            </button>
            <a href="{{ route('admin.claims.index', ['dealership' => $dealership->id]) }}" wire:navigate class="btn-primary">
                <x-ui.icon name="file-text" class="size-4" />
                View claims
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card label="Annual allocation" :value="Money::format($this->metrics['allocation'])" :hint="$year.' programme year'" icon="wallet" />
        <x-ui.stat-card label="Approved spend" :value="Money::format($this->metrics['approved_spend'])" :hint="$this->metrics['approved'].' approved claims'" icon="check-circle" tone="emerald" />
        <x-ui.stat-card label="Committed" :value="Money::format($this->metrics['committed'])" :hint="$this->metrics['pending'].' claims in review'" icon="clock" tone="amber" />
        <x-ui.stat-card label="Remaining" :value="Money::format($this->metrics['remaining'])" hint="After approved and pending claims" icon="circle-dollar-sign" :tone="$this->metrics['remaining'] < 0 ? 'red' : 'blue'" />
    </div>

    <div class="mt-5 grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="space-y-5">
            <section class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">Budget performance</h2>
                        <p class="section-subtitle">{{ $year }} allocation and reimbursement position.</p>
                    </div>
                    <span class="rounded-full border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-600">{{ $this->metrics['utilisation'] }}% utilised</span>
                </div>
                <div class="card-body">
                    <x-ui.progress :percent="$this->metrics['utilisation']" show-label />

                    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-lg border border-neutral-200 p-3">
                            <p class="text-xs text-neutral-500">Approved expenditure</p>
                            <p class="mt-1 text-base font-semibold text-neutral-900">{{ Money::format($this->metrics['approved_spend']) }}</p>
                        </div>
                        <div class="rounded-lg border border-neutral-200 p-3">
                            <p class="text-xs text-neutral-500">Pending approval</p>
                            <p class="mt-1 text-base font-semibold text-neutral-900">{{ Money::format($this->metrics['committed']) }}</p>
                        </div>
                        <div class="rounded-lg border border-neutral-200 p-3">
                            <p class="text-xs text-neutral-500">Reimbursed</p>
                            <p class="mt-1 text-base font-semibold text-emerald-700">{{ Money::format($this->metrics['reimbursed']) }}</p>
                        </div>
                        <div class="rounded-lg border border-neutral-200 p-3">
                            <p class="text-xs text-neutral-500">Outstanding reimbursement</p>
                            <p class="mt-1 text-base font-semibold text-neutral-900">{{ Money::format($this->metrics['outstanding']) }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">Claim history</h2>
                        <p class="section-subtitle">{{ $this->metrics['claims'] }} claims in {{ $year }}.</p>
                    </div>
                    <a href="{{ route('admin.claims.index', ['dealership' => $dealership->id]) }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">Open in claims</a>
                </div>

                @if ($this->claims->isEmpty())
                    <div class="p-5">
                        <x-ui.empty-state icon="file-text" title="No claims for {{ $year }}" description="This dealership has not submitted claims in the selected year." />
                    </div>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Claim</th>
                                    <th>Activity</th>
                                    <th class="text-right">Expenditure</th>
                                    <th class="text-right">Approved</th>
                                    <th>Status</th>
                                    <th class="text-right"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->claims as $claim)
                                    <tr wire:key="claim-{{ $claim->id }}">
                                        <td>
                                            <div class="font-medium text-neutral-900">{{ $claim->reference }}</div>
                                            <div class="text-xs text-neutral-400">{{ $claim->submitted_at?->format('d M Y') }}</div>
                                        </td>
                                        <td>
                                            <div class="max-w-[14rem] truncate text-neutral-700">{{ $claim->title }}</div>
                                            <div class="text-xs text-neutral-400">{{ $claim->category->name }}</div>
                                        </td>
                                        <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($claim->expenditure_cents) }}</td>
                                        <td class="whitespace-nowrap text-right text-neutral-700">{{ $claim->approved_amount_cents ? Money::format($claim->approved_amount_cents) : '—' }}</td>
                                        <td><x-ui.status-badge :status="$claim->status" /></td>
                                        <td class="text-right">
                                            <a href="{{ route('admin.claims.show', $claim) }}" wire:navigate class="btn-ghost btn-sm">Review <x-ui.icon name="arrow-right" class="size-3.5" /></a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="space-y-5">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Dealership profile</h2>
                </div>
                <div class="card-body space-y-4 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-neutral-500">Status</span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium {{ $dealership->is_active ? 'text-emerald-700' : 'text-neutral-500' }}">
                            <span class="size-1.5 rounded-full {{ $dealership->is_active ? 'bg-emerald-500' : 'bg-neutral-400' }}"></span>
                            {{ $dealership->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <span class="text-neutral-500">Contact</span>
                        <span class="text-right">
                            <span class="block font-medium text-neutral-900">{{ $dealership->contact_name }}</span>
                            <span class="block text-xs text-neutral-500">{{ $dealership->contact_email }}</span>
                            <span class="block text-xs text-neutral-500">{{ $dealership->contact_phone }}</span>
                        </span>
                    </div>
                    <div class="flex items-start justify-between gap-3 border-t border-neutral-100 pt-3">
                        <span class="text-neutral-500">Location</span>
                        <span class="text-right">
                            <span class="block font-medium text-neutral-900">{{ $dealership->city }}</span>
                            <span class="block text-xs text-neutral-500">{{ $dealership->province }} · {{ $dealership->region }}</span>
                        </span>
                    </div>

                    <button type="button" wire:click="toggleActive" class="btn-secondary btn-sm w-full">
                        {{ $dealership->is_active ? 'Deactivate dealership' : 'Activate dealership' }}
                    </button>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Portal users</h2>
                </div>
                <div class="divide-y divide-neutral-100">
                    @forelse ($dealership->users as $user)
                        <div class="flex items-center gap-3 px-5 py-3">
                            <x-ui.avatar :initials="$user->initials()" :name="$user->name" size="sm" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-neutral-900">{{ $user->name }}</p>
                                <p class="truncate text-xs text-neutral-500">{{ $user->email }}</p>
                            </div>
                        </div>
                    @empty
                        <div class="px-5 py-6 text-center text-sm text-neutral-500">No portal users linked.</div>
                    @endforelse
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Allocation history</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    @foreach ($dealership->allocations->sortByDesc('year')->take(4) as $allocation)
                        <div class="flex items-center justify-between">
                            <span class="text-neutral-500">{{ $allocation->year }}</span>
                            <span class="font-medium text-neutral-900">{{ Money::format($allocation->allocated_cents) }}</span>
                        </div>
                    @endforeach
                    @if ($dealership->allocations->isEmpty())
                        <p class="text-neutral-500">No allocations captured yet.</p>
                    @endif
                </div>
            </section>
        </div>
    </div>

    <flux:modal name="dealership-allocation" class="md:w-[28rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Manage annual budget</h2>
                <p class="mt-1 text-sm text-neutral-500">{{ $dealership->name }} · {{ $year }}</p>
            </div>

            <div>
                <label class="label">Annual allocation (ZAR) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                    <input type="number" step="0.01" min="0" wire:model="allocationForm.allocated" class="input pl-8">
                </div>
                @error('allocationForm.allocated') <p class="error">{{ $message }}</p> @enderror
                <p class="help">A minimum of {{ Money::format($dealership->approvedExpenditureCents($year)) }} has already been approved.</p>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeAllocation" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="saveAllocation" class="btn-primary">Save allocation</button>
            </div>
        </div>
    </flux:modal>
</div>
