<?php

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Reports')] class extends Component {
    #[Url(history: true)]
    public int $year;

    public function mount(): void
    {
        $this->year = Setting::financialYear();
    }

    public function updatingYear(): void
    {
        unset(
            $this->summary,
            $this->provincialBreakdown,
            $this->categoryBreakdown,
            $this->monthlySeries,
            $this->topDealerships,
            $this->outstandingReimbursements,
        );
    }

    #[Computed]
    public function summary(): array
    {
        $claims = Claim::query()->forYear($this->year)->get();

        $approved = $claims->filter(fn (Claim $claim) => $claim->status->isApproved());
        $pending = $claims->filter(fn (Claim $claim) => $claim->status->isPending());
        $rejected = $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Rejected);
        $decided = $approved->count() + $rejected->count();

        $allocated = (int) BudgetAllocation::query()->where('year', $this->year)->sum('allocated_cents');
        $approvedSpend = (int) $approved->sum('expenditure_cents');

        return [
            'allocated' => $allocated,
            'approved_spend' => $approvedSpend,
            'committed' => (int) $pending->sum('expenditure_cents'),
            'remaining' => $allocated - $approvedSpend - (int) $pending->sum('expenditure_cents'),
            'reimbursed' => (int) $claims->where('status', ClaimStatus::Paid)->sum('approved_amount_cents'),
            'outstanding' => (int) $claims->where('status', ClaimStatus::Approved)->sum('approved_amount_cents'),
            'expected' => (int) $approved->sum('expected_reimbursement_cents'),
            'claims' => $claims->count(),
            'approved_claims' => $approved->count(),
            'pending_claims' => $pending->count(),
            'rejected_claims' => $rejected->count(),
            'approval_rate' => $decided > 0 ? round(($approved->count() / $decided) * 100, 1) : 0,
            'average_claim' => $claims->count() > 0 ? (int) round($claims->avg('expenditure_cents')) : 0,
            'utilisation' => $allocated > 0 ? round((($approvedSpend + (int) $pending->sum('expenditure_cents')) / $allocated) * 100, 1) : 0,
        ];
    }

    #[Computed]
    public function provincialBreakdown(): array
    {
        $allocations = BudgetAllocation::query()
            ->where('year', $this->year)
            ->selectRaw('dealership_id, sum(allocated_cents) as total')
            ->groupBy('dealership_id')
            ->pluck('total', 'dealership_id');

        $claimStats = Claim::query()
            ->forYear($this->year)
            ->get(['id', 'dealership_id', 'status', 'expenditure_cents'])
            ->groupBy('dealership_id');

        return Dealership::query()
            ->orderBy('province')
            ->get(['id', 'province'])
            ->groupBy('province')
            ->map(function ($dealerships, $province) use ($allocations, $claimStats) {
                $allocation = 0;
                $approved = 0;
                $pending = 0;
                $claims = 0;

                foreach ($dealerships as $dealership) {
                    $allocation += (int) ($allocations[$dealership->id] ?? 0);

                    $dealerClaims = $claimStats->get($dealership->id, collect());
                    $claims += $dealerClaims->count();
                    $approved += (int) $dealerClaims->filter(fn (Claim $claim) => $claim->status->isApproved())->sum('expenditure_cents');
                    $pending += (int) $dealerClaims->filter(fn (Claim $claim) => $claim->status->isPending())->sum('expenditure_cents');
                }

                return [
                    'province' => $province,
                    'dealerships' => $dealerships->count(),
                    'allocation' => $allocation,
                    'approved' => $approved,
                    'pending' => $pending,
                    'remaining' => $allocation - $approved - $pending,
                    'claims' => $claims,
                    'utilisation' => $allocation > 0 ? round((($approved + $pending) / $allocation) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('approved')
            ->values()
            ->all();
    }

    #[Computed]
    public function categoryBreakdown(): array
    {
        $claims = Claim::query()
            ->with('category')
            ->forYear($this->year)
            ->get();

        return ActivityCategory::query()
            ->orderBy('name')
            ->get()
            ->map(function (ActivityCategory $category) use ($claims) {
                $categoryClaims = $claims->where('activity_category_id', $category->id);
                $approved = $categoryClaims->filter(fn (Claim $claim) => $claim->status->isApproved());

                return [
                    'name' => $category->name,
                    'percentage' => $category->reimbursement_percentage,
                    'claims' => $categoryClaims->count(),
                    'expenditure' => (int) $categoryClaims->sum('expenditure_cents'),
                    'approved_reimbursement' => (int) $approved->sum('approved_amount_cents'),
                    'average' => $categoryClaims->count() > 0 ? (int) round($categoryClaims->avg('expenditure_cents')) : 0,
                ];
            })
            ->sortByDesc('expenditure')
            ->values()
            ->all();
    }

    #[Computed]
    public function monthlySeries(): array
    {
        $claims = Claim::query()->forYear($this->year)->get(['id', 'submitted_at', 'expenditure_cents']);

        return collect(range(1, 12))->map(function (int $month) use ($claims) {
            $monthClaims = $claims->filter(fn (Claim $claim) => $claim->submitted_at?->month === $month);
            $value = (int) $monthClaims->sum('expenditure_cents');

            return [
                'label' => now()->month($month)->format('M'),
                'value' => $value,
                'count' => $monthClaims->count(),
                'display' => Money::format($value, false),
            ];
        })->all();
    }

    #[Computed]
    public function topDealerships(): array
    {
        return Dealership::query()
            ->withSum(['claims as approved_spend' => fn ($query) => $query->forYear($this->year)->approved()], 'expenditure_cents')
            ->withSum(['claims as pending_spend' => fn ($query) => $query->forYear($this->year)->pending()], 'expenditure_cents')
            ->withSum(['claims as claim_count' => fn ($query) => $query->forYear($this->year)], 'id')
            ->get()
            ->map(function (Dealership $dealership) {
                $approved = (int) ($dealership->approved_spend ?? 0);
                $pending = (int) ($dealership->pending_spend ?? 0);
                $allocation = $dealership->allocatedCents($this->year);

                return [
                    'id' => $dealership->id,
                    'name' => $dealership->name,
                    'code' => $dealership->code,
                    'province' => $dealership->province,
                    'allocation' => $allocation,
                    'approved' => $approved,
                    'pending' => $pending,
                    'remaining' => $allocation - $approved - $pending,
                    'claims' => (int) ($dealership->claim_count ?? 0),
                    'utilisation' => $allocation > 0 ? round((($approved + $pending) / $allocation) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('approved')
            ->take(10)
            ->values()
            ->all();
    }

    #[Computed]
    public function outstandingReimbursements()
    {
        return Claim::query()
            ->with(['dealership', 'category'])
            ->forYear($this->year)
            ->where('status', ClaimStatus::Approved)
            ->orderBy('reviewed_at')
            ->limit(8)
            ->get();
    }

    public function clearFilters(): void
    {
        $this->year = Setting::financialYear();
        $this->updatingYear();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Reports"
        :description="'Marketing fund performance, budget utilisation and reimbursement reporting for '.$year.'.'"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Reports']]"
    >
        <x-slot:actions>
            <select wire:model.live="year" class="select w-28">
                @foreach (range((int) now()->year, (int) now()->year - 2) as $yearOption)
                    <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                @endforeach
            </select>
            <a href="{{ route('admin.reports.export', ['year' => $year]) }}" class="btn-primary">
                <x-ui.icon name="download" class="size-4" />
                Export report
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat-card
            label="Total allocated"
            :value="Money::format($this->summary['allocated'])"
            :hint="$year.' programme year'"
            icon="wallet"
        />
        <x-ui.stat-card
            label="Approved expenditure"
            :value="Money::format($this->summary['approved_spend'])"
            :hint="$this->summary['approved_claims'].' approved claims'"
            icon="check-circle"
            tone="emerald"
        />
        <x-ui.stat-card
            label="Committed (pending)"
            :value="Money::format($this->summary['committed'])"
            :hint="$this->summary['pending_claims'].' claims in review'"
            icon="clock"
            tone="amber"
        />
        <x-ui.stat-card
            label="Available budget"
            :value="Money::format($this->summary['remaining'])"
            hint="After approved and committed claims"
            icon="circle-dollar-sign"
            :tone="$this->summary['remaining'] < 0 ? 'red' : 'blue'"
        />
    </div>

    <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-neutral-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-medium text-neutral-500">Claims submitted</p>
            <p class="mt-1.5 text-xl font-semibold tracking-tight text-neutral-900">{{ $this->summary['claims'] }}</p>
            <p class="mt-0.5 text-xs text-neutral-500">Average {{ Money::format($this->summary['average_claim']) }}</p>
        </div>
        <div class="rounded-xl border border-neutral-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-medium text-neutral-500">Approval rate</p>
            <p class="mt-1.5 text-xl font-semibold tracking-tight text-neutral-900">{{ $this->summary['approval_rate'] }}%</p>
            <p class="mt-0.5 text-xs text-neutral-500">{{ $this->summary['rejected_claims'] }} rejected claims</p>
        </div>
        <div class="rounded-xl border border-neutral-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-medium text-neutral-500">Budget utilisation</p>
            <p class="mt-1.5 text-xl font-semibold tracking-tight text-neutral-900">{{ $this->summary['utilisation'] }}%</p>
            <div class="mt-2"><x-ui.progress :percent="$this->summary['utilisation']" /></div>
        </div>
        <div class="rounded-xl border border-neutral-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-medium text-neutral-500">Outstanding reimbursements</p>
            <p class="mt-1.5 text-xl font-semibold tracking-tight text-neutral-900">{{ Money::format($this->summary['outstanding']) }}</p>
            <p class="mt-0.5 text-xs text-neutral-500">{{ Money::format($this->summary['reimbursed']) }} already paid</p>
        </div>
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Expenditure by province</h2>
                    <p class="section-subtitle">Budget distribution and claim performance by region.</p>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Province</th>
                            <th class="text-center">Dealers</th>
                            <th class="text-right">Allocation</th>
                            <th class="text-right">Approved</th>
                            <th class="text-right">Pending</th>
                            <th class="w-32">Utilisation</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->provincialBreakdown as $province)
                            <tr wire:key="province-{{ $province['province'] }}">
                                <td>
                                    <div class="font-medium text-neutral-800">{{ $province['province'] }}</div>
                                    <div class="text-xs text-neutral-400">{{ $province['claims'] }} claims</div>
                                </td>
                                <td class="text-center text-neutral-600">{{ $province['dealerships'] }}</td>
                                <td class="whitespace-nowrap text-right text-neutral-700">{{ Money::format($province['allocation']) }}</td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($province['approved']) }}</td>
                                <td class="whitespace-nowrap text-right text-neutral-600">{{ Money::format($province['pending']) }}</td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1"><x-ui.progress :percent="$province['utilisation']" /></div>
                                        <span class="w-10 text-right text-xs text-neutral-500">{{ $province['utilisation'] }}%</span>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Submission value</h2>
                    <p class="section-subtitle">Claim expenditure by month.</p>
                </div>
            </div>
            <div class="card-body">
                <x-ui.bar-chart :series="$this->monthlySeries" :height="180" />

                <dl class="mt-5 space-y-2.5 border-t border-neutral-100 pt-4 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-neutral-500">Expected reimbursement</dt>
                        <dd class="font-medium text-neutral-900">{{ Money::format($this->summary['expected']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-neutral-500">Reimbursed to date</dt>
                        <dd class="font-medium text-emerald-700">{{ Money::format($this->summary['reimbursed']) }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-neutral-500">Outstanding</dt>
                        <dd class="font-semibold text-neutral-900">{{ Money::format($this->summary['outstanding']) }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-2">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Spend by activity category</h2>
                    <p class="section-subtitle">Where dealerships are investing the fund.</p>
                </div>
            </div>

            @if (count($this->categoryBreakdown) === 0)
                <div class="p-5">
                    <x-ui.empty-state icon="tags" title="No activity categories" description="Create categories to report on claim activity." />
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th class="text-center">Rate</th>
                                <th class="text-center">Claims</th>
                                <th class="text-right">Expenditure</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->categoryBreakdown as $category)
                                <tr wire:key="category-{{ $category['name'] }}">
                                    <td class="font-medium text-neutral-800">{{ $category['name'] }}</td>
                                    <td class="text-center text-xs text-neutral-500">{{ $category['percentage'] }}%</td>
                                    <td class="text-center text-neutral-600">{{ $category['claims'] }}</td>
                                    <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($category['expenditure']) }}</td>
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
                    <h2 class="section-title">Highest spending dealerships</h2>
                    <p class="section-subtitle">Ranked by approved expenditure.</p>
                </div>
                <a href="{{ route('admin.dealerships.index') }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">All dealerships</a>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Dealership</th>
                            <th class="text-right">Approved</th>
                            <th class="text-right">Remaining</th>
                            <th class="text-right">Claims</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->topDealerships as $dealer)
                            <tr wire:key="dealer-{{ $dealer['id'] }}">
                                <td>
                                    <a href="{{ route('admin.dealerships.show', $dealer['id']) }}" wire:navigate class="font-medium text-neutral-800 hover:underline">{{ $dealer['name'] }}</a>
                                    <div class="text-xs text-neutral-400">{{ $dealer['province'] }}</div>
                                </td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($dealer['approved']) }}</td>
                                <td class="whitespace-nowrap text-right text-neutral-600">{{ Money::format($dealer['remaining']) }}</td>
                                <td class="text-right text-neutral-600">{{ $dealer['claims'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-5 card">
        <div class="card-header">
            <div>
                <h2 class="section-title">Outstanding reimbursements</h2>
                <p class="section-subtitle">Approved claims awaiting payment in {{ $year }}.</p>
            </div>
            <a href="{{ route('admin.claims.index', ['status' => 'approved']) }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">View approved claims</a>
        </div>

        @if ($this->outstandingReimbursements->isEmpty())
            <div class="p-5">
                <x-ui.empty-state icon="banknote" title="No outstanding reimbursements" description="Every approved claim has been paid." />
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Claim</th>
                            <th>Dealership</th>
                            <th>Approved</th>
                            <th class="text-right">Amount</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->outstandingReimbursements as $claim)
                            <tr wire:key="outstanding-{{ $claim->id }}">
                                <td>
                                    <div class="font-medium text-neutral-900">{{ $claim->reference }}</div>
                                    <div class="max-w-[16rem] truncate text-xs text-neutral-400">{{ $claim->title }}</div>
                                </td>
                                <td>
                                    <div class="text-neutral-700">{{ $claim->dealership->name }}</div>
                                    <div class="text-xs text-neutral-400">{{ $claim->dealership->code }}</div>
                                </td>
                                <td class="whitespace-nowrap text-xs text-neutral-500">{{ $claim->reviewed_at?->format('d M Y') }}</td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($claim->approved_amount_cents) }}</td>
                                <td class="text-right">
                                    <a href="{{ route('admin.claims.show', $claim) }}" wire:navigate class="btn-secondary btn-sm">Open claim</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
