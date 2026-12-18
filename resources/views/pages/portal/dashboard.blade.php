<?php

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\Setting;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dealership dashboard')] class extends Component {
    public int $year;

    public function mount(): void
    {
        $this->year = Setting::financialYear();
    }

    #[Computed]
    public function dealership()
    {
        return auth()->user()->dealership;
    }

    #[Computed]
    public function metrics(): array
    {
        $dealership = $this->dealership;

        $claims = $dealership->claims()->with('category')->forYear($this->year)->get();

        $pending = $claims->filter(fn (Claim $claim) => $claim->status->isPending());
        $approved = $claims->filter(fn (Claim $claim) => $claim->status->isApproved());
        $infoRequested = $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::InfoRequested);

        return [
            'allocation' => $dealership->allocatedCents($this->year),
            'approved_spend' => (int) $approved->sum('expenditure_cents'),
            'committed' => (int) $pending->sum('expenditure_cents'),
            'remaining' => $dealership->remainingCents($this->year),
            'reimbursed' => $dealership->reimbursedCents($this->year),
            'outstanding' => $dealership->outstandingReimbursementCents($this->year),
            'expected' => (int) $approved->sum('expected_reimbursement_cents'),
            'utilisation' => $dealership->utilisationPercentage($this->year),
            'pending_count' => $pending->count(),
            'approved_count' => $approved->count(),
            'info_count' => $infoRequested->count(),
            'total_claims' => $claims->count(),
        ];
    }

    #[Computed]
    public function recentClaims()
    {
        return $this->dealership->claims()
            ->with('category')
            ->latest('submitted_at')
            ->limit(6)
            ->get();
    }

    #[Computed]
    public function monthlySeries(): array
    {
        $claims = $this->dealership->claims()->forYear($this->year)->get(['id', 'submitted_at', 'expenditure_cents']);

        return collect(range(5, 0))->map(function (int $monthsAgo) use ($claims) {
            $month = now()->subMonths($monthsAgo);

            $total = $claims
                ->filter(fn (Claim $claim) => $claim->submitted_at?->format('Y-m') === $month->format('Y-m'))
                ->sum('expenditure_cents');

            return [
                'label' => $month->format('M'),
                'value' => $total,
                'display' => Money::format($total, false),
            ];
        })->all();
    }

    #[Computed]
    public function categorySplit(): array
    {
        $colors = ['#171717', '#525252', '#a3a3a3', '#d4d4d4', '#737373'];

        $claims = $this->dealership->claims()
            ->with('category')
            ->forYear($this->year)
            ->get();

        $grouped = $claims
            ->groupBy(fn (Claim $claim) => $claim->category->name)
            ->map(fn ($items, $name) => [
                'label' => $name,
                'value' => (int) $items->sum('expenditure_cents'),
                'display' => Money::format((int) $items->sum('expenditure_cents'), false),
            ])
            ->sortByDesc('value')
            ->values();

        return $grouped->map(fn (array $segment, int $index) => [
            ...$segment,
            'color' => $colors[$index % count($colors)],
        ])->all();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Dealership dashboard"
        :description="'Marketing fund position for '.$this->dealership->name.' in '.$this->year.'.'"
        :breadcrumbs="[['label' => 'Dashboard']]"
    >
        <x-slot:actions>
            <a href="{{ route('portal.claims.create') }}" wire:navigate class="btn-primary">
                <x-ui.icon name="plus" class="size-4" />
                Submit a claim
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($this->metrics['info_count'] > 0)
        <div class="mb-5">
            <x-ui.alert tone="warning" icon="alert-circle">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span>
                        <span class="font-medium">{{ $this->metrics['info_count'] }} {{ \Illuminate\Support\Str::plural('claim', $this->metrics['info_count']) }}</span>
                        {{ $this->metrics['info_count'] === 1 ? 'needs' : 'need' }} more information before VWSA can continue the review.
                    </span>
                    <a href="{{ route('portal.claims.index', ['status' => 'info_requested']) }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-semibold underline underline-offset-2">
                        Review requests
                        <x-ui.icon name="arrow-right" class="size-3.5" />
                    </a>
                </div>
            </x-ui.alert>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card
            label="Annual allocation"
            :value="Money::format($this->metrics['allocation'])"
            :hint="$this->year.' marketing fund'"
            icon="wallet"
            tone="neutral"
        />
        <x-ui.stat-card
            label="Approved spend"
            :value="Money::format($this->metrics['approved_spend'])"
            :hint="$this->metrics['approved_count'].' approved claims'"
            icon="check-circle"
            tone="emerald"
        />
        <x-ui.stat-card
            label="Committed"
            :value="Money::format($this->metrics['committed'])"
            :hint="$this->metrics['pending_count'].' claims in review'"
            icon="clock"
            tone="amber"
        />
        <x-ui.stat-card
            label="Remaining budget"
            :value="Money::format($this->metrics['remaining'])"
            hint="After approved and committed claims"
            icon="circle-dollar-sign"
            :tone="$this->metrics['remaining'] < 0 ? 'red' : 'blue'"
        />
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Budget overview</h2>
                    <p class="section-subtitle">Your allocation and how it has been used.</p>
                </div>
                <span class="rounded-full border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-600">{{ $this->year }}</span>
            </div>

            <div class="card-body">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-neutral-500">Available to commit</p>
                        <p class="mt-1 text-3xl font-semibold tracking-tight {{ $this->metrics['remaining'] < 0 ? 'text-red-600' : 'text-neutral-900' }}">
                            {{ Money::format($this->metrics['remaining']) }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-xs text-neutral-500">Allocation</p>
                        <p class="text-sm font-semibold text-neutral-900">{{ Money::format($this->metrics['allocation']) }}</p>
                    </div>
                </div>

                <div class="mt-5">
                    <x-ui.progress :percent="$this->metrics['utilisation']" show-label />
                </div>

                <dl class="mt-6 divide-y divide-neutral-100">
                    <div class="flex items-center justify-between gap-4 py-2.5 text-sm">
                        <dt class="flex items-center gap-2 text-neutral-500"><span class="size-2 rounded-full bg-emerald-500"></span> Approved expenditure</dt>
                        <dd class="font-medium text-neutral-900">{{ Money::format($this->metrics['approved_spend']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5 text-sm">
                        <dt class="flex items-center gap-2 text-neutral-500"><span class="size-2 rounded-full bg-amber-400"></span> Pending approval</dt>
                        <dd class="font-medium text-neutral-900">{{ Money::format($this->metrics['committed']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-2.5 text-sm">
                        <dt class="flex items-center gap-2 text-neutral-500"><span class="size-2 rounded-full bg-neutral-300"></span> Uncommitted balance</dt>
                        <dd class="font-medium text-neutral-900">{{ Money::format($this->metrics['remaining']) }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="space-y-5">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">Reimbursement summary</h2>
                        <p class="section-subtitle">Approved claims and payments.</p>
                    </div>
                    <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                        <x-ui.icon name="banknote" class="size-4" />
                    </span>
                </div>
                <div class="card-body space-y-3">
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-neutral-500">Approved value</span>
                        <span class="font-medium text-neutral-900">{{ Money::format($this->metrics['expected']) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-neutral-500">Reimbursed to date</span>
                        <span class="font-medium text-emerald-700">{{ Money::format($this->metrics['reimbursed']) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-neutral-100 pt-3 text-sm">
                        <span class="font-medium text-neutral-700">Outstanding</span>
                        <span class="font-semibold text-neutral-900">{{ Money::format($this->metrics['outstanding']) }}</span>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 class="section-title">Quick actions</h2>
                        <p class="section-subtitle">Common dealership tasks.</p>
                    </div>
                </div>
                <div class="p-2">
                    <a href="{{ route('portal.claims.create') }}" wire:navigate class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-neutral-700 transition hover:bg-neutral-50">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600"><x-ui.icon name="plus" class="size-4" /></span>
                        <span class="flex-1">Submit a marketing claim</span>
                        <x-ui.icon name="chevron-right" class="size-4 text-neutral-300" />
                    </a>
                    <a href="{{ route('portal.claims.index') }}" wire:navigate class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-neutral-700 transition hover:bg-neutral-50">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600"><x-ui.icon name="file-text" class="size-4" /></span>
                        <span class="flex-1">Track my claims</span>
                        <x-ui.icon name="chevron-right" class="size-4 text-neutral-300" />
                    </a>
                    <a href="{{ route('portal.claims.export') }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm text-neutral-700 transition hover:bg-neutral-50">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600"><x-ui.icon name="download" class="size-4" /></span>
                        <span class="flex-1">Download claim records</span>
                        <x-ui.icon name="chevron-right" class="size-4 text-neutral-300" />
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Recent claims</h2>
                    <p class="section-subtitle">Latest submissions from your dealership.</p>
                </div>
                <a href="{{ route('portal.claims.index') }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">View all</a>
            </div>

            @if ($this->recentClaims->isEmpty())
                <div class="p-5">
                    <x-ui.empty-state
                        icon="file-text"
                        title="No claims submitted yet"
                        description="Start your first marketing fund claim and track its progress here."
                    >
                        <x-slot:action>
                            <a href="{{ route('portal.claims.create') }}" wire:navigate class="btn-primary">Submit a claim</a>
                        </x-slot:action>
                    </x-ui.empty-state>
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Claim</th>
                                <th>Activity</th>
                                <th>Submitted</th>
                                <th class="text-right">Expenditure</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->recentClaims as $claim)
                                <tr>
                                    <td>
                                        <a href="{{ route('portal.claims.show', $claim) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $claim->reference }}</a>
                                    </td>
                                    <td>
                                        <div class="max-w-[15rem] truncate text-neutral-700">{{ $claim->title }}</div>
                                        <div class="text-xs text-neutral-400">{{ $claim->category->name }}</div>
                                    </td>
                                    <td class="whitespace-nowrap text-xs text-neutral-500">{{ $claim->submitted_at?->format('d M Y') }}</td>
                                    <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($claim->expenditure_cents) }}</td>
                                    <td><x-ui.status-badge :status="$claim->status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Spend by category</h2>
                    <p class="section-subtitle">{{ $this->year }} activity mix.</p>
                </div>
            </div>
            <div class="card-body">
                @if (count($this->categorySplit) === 0)
                    <x-ui.empty-state icon="bar-chart-3" title="No spend to chart" description="Category spend appears once claims are submitted." />
                @else
                    <x-ui.donut-chart
                        :segments="$this->categorySplit"
                        center-label="Total"
                        :center-value="Money::format($this->metrics['approved_spend'] + $this->metrics['committed'], false)"
                    />
                @endif
            </div>
        </div>
    </div>

    <div class="mt-5 card">
        <div class="card-header">
            <div>
                <h2 class="section-title">Submission activity</h2>
                <p class="section-subtitle">Claim value submitted over the last six months.</p>
            </div>
        </div>
        <div class="card-body">
            <x-ui.bar-chart :series="$this->monthlySeries" :height="150" />
        </div>
    </div>
</div>
