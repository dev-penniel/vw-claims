<?php

use App\Enums\ClaimStatus;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Administration dashboard')] class extends Component {
    public int $year;

    public function mount(): void
    {
        $this->year = Setting::financialYear();
    }

    #[Computed]
    public function metrics(): array
    {
        $claims = Claim::query()->with(['dealership', 'category'])->forYear($this->year)->get();

        $pending = $claims->filter(fn (Claim $claim) => $claim->status->isPending());
        $approved = $claims->filter(fn (Claim $claim) => $claim->status->isApproved());
        $approvedAwaitingPayment = $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Approved);

        return [
            'allocated' => (int) BudgetAllocation::query()->where('year', $this->year)->sum('allocated_cents'),
            'submitted_count' => $claims->count(),
            'submitted_value' => (int) $claims->sum('expenditure_cents'),
            'pending_count' => $pending->count(),
            'pending_value' => (int) $pending->sum('expenditure_cents'),
            'approved_count' => $approved->count(),
            'approved_value' => (int) $approved->sum('expenditure_cents'),
            'approved_reimbursement' => (int) $approved->sum('approved_amount_cents'),
            'outstanding' => (int) $approvedAwaitingPayment->sum('approved_amount_cents'),
            'paid_count' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Paid)->count(),
            'dealership_count' => Dealership::query()->where('is_active', true)->count(),
            'total_dealerships' => Dealership::query()->count(),
        ];
    }

    #[Computed]
    public function reviewQueue()
    {
        return Claim::query()
            ->with(['dealership', 'category'])
            ->pending()
            ->orderByRaw("CASE WHEN status = 'info_requested' THEN 0 WHEN status = 'submitted' THEN 1 ELSE 2 END")
            ->latest('submitted_at')
            ->limit(6)
            ->get();
    }

    #[Computed]
    public function monthlySeries(): array
    {
        $claims = Claim::query()->forYear($this->year)->get(['id', 'submitted_at', 'expenditure_cents']);

        return collect(range(5, 0))->map(function (int $monthsAgo) use ($claims) {
            $month = now()->subMonths($monthsAgo);

            $count = $claims
                ->filter(fn (Claim $claim) => $claim->submitted_at?->format('Y-m') === $month->format('Y-m'))
                ->count();

            return [
                'label' => $month->format('M'),
                'value' => $count,
                'display' => $count.' claims',
            ];
        })->all();
    }

    #[Computed]
    public function statusSplit(): array
    {
        $claims = Claim::query()->forYear($this->year)->get(['id', 'status']);
        $colors = [
            'submitted' => '#3b82f6',
            'under_review' => '#f59e0b',
            'info_requested' => '#f97316',
            'approved' => '#059669',
            'rejected' => '#dc2626',
            'paid' => '#16a34a',
        ];

        return collect(ClaimStatus::cases())
            ->map(function (ClaimStatus $status) use ($claims, $colors) {
                $count = $claims->filter(fn (Claim $claim) => $claim->status === $status)->count();

                return [
                    'label' => $status->label(),
                    'value' => $count,
                    'display' => $count,
                    'color' => $colors[$status->value],
                ];
            })
            ->filter(fn (array $segment) => $segment['value'] > 0)
            ->values()
            ->all();
    }

    #[Computed]
    public function topDealerships(): array
    {
        $allocations = BudgetAllocation::query()->where('year', $this->year)->pluck('allocated_cents', 'dealership_id');

        return Claim::query()
            ->with('dealership')
            ->forYear($this->year)
            ->get()
            ->groupBy('dealership_id')
            ->map(function ($claims) use ($allocations) {
                $dealership = $claims->first()->dealership;
                $allocation = (int) ($allocations[$dealership->id] ?? 0);
                $spend = (int) $claims->filter(fn (Claim $claim) => $claim->status->isApproved())->sum('expenditure_cents');

                return [
                    'name' => $dealership->name,
                    'code' => $dealership->code,
                    'city' => $dealership->city,
                    'spend' => $spend,
                    'allocation' => $allocation,
                    'utilisation' => $allocation > 0 ? round(($spend / $allocation) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('spend')
            ->take(5)
            ->values()
            ->all();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Administration dashboard"
        :description="'VWSA dealership marketing fund performance for the '.$this->year.' programme year.'"
        :breadcrumbs="[['label' => 'Dashboard']]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.reports') }}" wire:navigate class="btn-secondary">
                <x-ui.icon name="bar-chart-3" class="size-4" />
                Reports
            </a>
            <a href="{{ route('admin.claims.index', ['status' => 'pending']) }}" wire:navigate class="btn-primary">
                <x-ui.icon name="inbox" class="size-4" />
                Review queue
                @if ($this->metrics['pending_count'] > 0)
                    <span class="rounded-full bg-white/15 px-1.5 text-[10px] font-semibold">{{ $this->metrics['pending_count'] }}</span>
                @endif
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <x-ui.stat-card
            label="Total allocated"
            :value="Money::format($this->metrics['allocated'])"
            :hint="$this->metrics['dealership_count'].' active dealerships'"
            icon="wallet"
        />
        <x-ui.stat-card
            label="Submitted claims"
            :value="$this->metrics['submitted_count']"
            :hint="Money::format($this->metrics['submitted_value']).' expenditure'"
            icon="file-text"
            tone="blue"
        />
        <x-ui.stat-card
            label="Approved claims"
            :value="$this->metrics['approved_count']"
            :hint="Money::format($this->metrics['approved_value']).' approved'"
            icon="check-circle"
            tone="emerald"
        />
        <x-ui.stat-card
            label="Pending review"
            :value="$this->metrics['pending_count']"
            :hint="Money::format($this->metrics['pending_value']).' awaiting decision'"
            icon="clock"
            tone="amber"
        />
        <x-ui.stat-card
            label="Outstanding reimbursements"
            :value="Money::format($this->metrics['outstanding'])"
            :hint="$this->metrics['paid_count'].' reimbursements paid'"
            icon="banknote"
            :tone="$this->metrics['outstanding'] > 0 ? 'orange' : 'neutral'"
        />
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Review queue</h2>
                    <p class="section-subtitle">Claims waiting for a VWSA decision.</p>
                </div>
                <a href="{{ route('admin.claims.index', ['status' => 'pending']) }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">View queue</a>
            </div>

            @if ($this->reviewQueue->isEmpty())
                <div class="p-5">
                    <x-ui.empty-state icon="check-circle" title="Review queue is clear" description="There are no claims waiting for a decision." />
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Claim</th>
                                <th>Dealership</th>
                                <th>Category</th>
                                <th class="text-right">Expenditure</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->reviewQueue as $claim)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.claims.show', $claim) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $claim->reference }}</a>
                                        <div class="mt-0.5 max-w-[13rem] truncate text-xs text-neutral-400">{{ $claim->title }}</div>
                                    </td>
                                    <td>
                                        <div class="max-w-[11rem] truncate text-neutral-700">{{ $claim->dealership->name }}</div>
                                        <div class="text-xs text-neutral-400">{{ $claim->dealership->code }}</div>
                                    </td>
                                    <td class="text-xs text-neutral-500">{{ $claim->category->name }}</td>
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
                    <h2 class="section-title">Claim status mix</h2>
                    <p class="section-subtitle">{{ $this->metrics['submitted_count'] }} claims this year.</p>
                </div>
            </div>
            <div class="card-body">
                @if (count($this->statusSplit) === 0)
                    <x-ui.empty-state icon="bar-chart-3" title="No claims yet" description="Status distribution appears here." />
                @else
                    <x-ui.donut-chart :segments="$this->statusSplit" center-label="Claims" :center-value="$this->metrics['submitted_count']" />
                @endif
            </div>
        </div>
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-3">
        <div class="card xl:col-span-2">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Dealership expenditure</h2>
                    <p class="section-subtitle">Highest approved spend for {{ $this->year }}.</p>
                </div>
                <a href="{{ route('admin.dealerships.index') }}" wire:navigate class="text-xs font-medium text-neutral-600 hover:text-neutral-900">All dealerships</a>
            </div>

            @if (count($this->topDealerships) === 0)
                <div class="p-5">
                    <x-ui.empty-state icon="building-2" title="No dealership spend" description="Approved claims will be ranked here." />
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Dealership</th>
                                <th class="text-right">Approved spend</th>
                                <th class="text-right">Allocation</th>
                                <th class="w-40">Utilisation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->topDealerships as $dealer)
                                <tr>
                                    <td>
                                        <div class="font-medium text-neutral-800">{{ $dealer['name'] }}</div>
                                        <div class="text-xs text-neutral-400">{{ $dealer['code'] }} · {{ $dealer['city'] }}</div>
                                    </td>
                                    <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($dealer['spend']) }}</td>
                                    <td class="whitespace-nowrap text-right text-xs text-neutral-500">{{ Money::format($dealer['allocation']) }}</td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <div class="flex-1"><x-ui.progress :percent="$dealer['utilisation']" /></div>
                                            <span class="w-9 text-right text-xs text-neutral-500">{{ $dealer['utilisation'] }}%</span>
                                        </div>
                                    </td>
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
                    <h2 class="section-title">Submission activity</h2>
                    <p class="section-subtitle">Claims received over six months.</p>
                </div>
            </div>
            <div class="card-body">
                <x-ui.bar-chart :series="$this->monthlySeries" :height="170" />
            </div>
        </div>
    </div>
</div>
