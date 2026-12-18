<?php

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Claims')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    #[Url(history: true)]
    public string $category = '';

    #[Url(history: true)]
    public string $dealership = '';

    #[Url(history: true)]
    public string $year = '';

    public function mount(): void
    {
        if ($this->year === '') {
            $this->year = (string) Setting::financialYear();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingCategory(): void
    {
        $this->resetPage();
    }

    public function updatingDealership(): void
    {
        $this->resetPage();
    }

    public function updatingYear(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = '';
        $this->category = '';
        $this->dealership = '';
        $this->year = (string) Setting::financialYear();
        $this->resetPage();
    }

    #[Computed]
    public function claims()
    {
        $query = Claim::query()
            ->with(['dealership', 'category'])
            ->latest('submitted_at');

        if ($this->search !== '') {
            $query->where(function ($query) {
                $query->where('reference', 'like', '%'.$this->search.'%')
                    ->orWhere('title', 'like', '%'.$this->search.'%')
                    ->orWhere('supplier_name', 'like', '%'.$this->search.'%')
                    ->orWhereHas('dealership', fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status === 'pending') {
            $query->pending();
        } elseif ($this->status !== '') {
            $query->where('status', $this->status);
        }

        if ($this->category !== '') {
            $query->where('activity_category_id', $this->category);
        }

        if ($this->dealership !== '') {
            $query->where('dealership_id', $this->dealership);
        }

        if ($this->year !== '' && $this->year !== 'all') {
            $query->forYear((int) $this->year);
        }

        return $query->paginate(15);
    }

    #[Computed]
    public function counts(): array
    {
        $query = Claim::query();

        if ($this->year !== '' && $this->year !== 'all') {
            $query->forYear((int) $this->year);
        }

        $claims = $query->get(['id', 'status']);

        return [
            'all' => $claims->count(),
            'pending' => $claims->filter(fn (Claim $claim) => $claim->status->isPending())->count(),
            'info_requested' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::InfoRequested)->count(),
            'approved' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Approved)->count(),
            'paid' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Paid)->count(),
            'rejected' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Rejected)->count(),
        ];
    }

    #[Computed]
    public function dealerships()
    {
        return Dealership::query()->orderBy('name')->get(['id', 'name', 'code']);
    }

    #[Computed]
    public function categories()
    {
        return ActivityCategory::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function pendingValue(): int
    {
        $query = Claim::query()->pending();

        if ($this->year !== '' && $this->year !== 'all') {
            $query->forYear((int) $this->year);
        }

        return (int) $query->sum('expenditure_cents');
    }
}; ?>

<div>
    <x-ui.page-header
        title="Claims"
        :description="'Review and track dealership marketing fund claims across the programme.'"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Claims']]"
    >
        <x-slot:actions>
            <a href="{{ route('admin.claims.export', array_filter(['search' => $search, 'status' => $status, 'dealership' => $dealership, 'year' => $year])) }}" class="btn-secondary">
                <x-ui.icon name="download" class="size-4" />
                Export CSV
            </a>
            <a href="{{ route('admin.claims.index', ['status' => 'pending']) }}" wire:navigate class="btn-primary">
                <x-ui.icon name="inbox" class="size-4" />
                Review queue
                <span class="rounded-full bg-white/15 px-1.5 text-[10px] font-semibold">{{ $this->counts['pending'] }}</span>
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($this->counts['pending'] > 0)
        <div class="mb-5">
            <x-ui.alert tone="warning" icon="clock">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span><span class="font-medium">{{ $this->counts['pending'] }} claims</span> worth {{ Money::format($this->pendingValue) }} are waiting for a decision.</span>
                    <button type="button" wire:click="setStatus('pending')" class="text-xs font-semibold underline underline-offset-2">Show review queue</button>
                </div>
            </x-ui.alert>
        </div>
    @endif

    @php($counts = $this->counts)

    <div class="mb-5 flex flex-wrap gap-2">
        @foreach ([
            ['key' => '', 'label' => 'All claims', 'count' => $counts['all']],
            ['key' => 'pending', 'label' => 'In review', 'count' => $counts['pending']],
            ['key' => 'info_requested', 'label' => 'Info requested', 'count' => $counts['info_requested']],
            ['key' => 'approved', 'label' => 'Approved', 'count' => $counts['approved']],
            ['key' => 'paid', 'label' => 'Reimbursed', 'count' => $counts['paid']],
            ['key' => 'rejected', 'label' => 'Rejected', 'count' => $counts['rejected']],
        ] as $tab)
            <button
                type="button"
                wire:click="setStatus('{{ $tab['key'] }}')"
                class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium transition {{ $status === $tab['key'] ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-200 bg-white text-neutral-600 hover:border-neutral-300 hover:text-neutral-900' }}"
            >
                {{ $tab['label'] }}
                <span class="rounded-full px-1.5 py-0.5 text-[10px] {{ $status === $tab['key'] ? 'bg-white/15 text-white' : 'bg-neutral-100 text-neutral-500' }}">{{ $tab['count'] }}</span>
            </button>
        @endforeach
    </div>

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-neutral-200 p-4">
            <div class="flex flex-col gap-2 lg:flex-row">
                <div class="relative flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-neutral-400">
                        <x-ui.icon name="search" class="size-4" />
                    </span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search reference, activity, supplier or dealership..." class="input pl-9">
                </div>

                <select wire:model.live="dealership" class="select lg:w-56">
                    <option value="">All dealerships</option>
                    @foreach ($this->dealerships as $dealer)
                        <option value="{{ $dealer->id }}">{{ $dealer->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="category" class="select lg:w-48">
                    <option value="">All categories</option>
                    @foreach ($this->categories as $categoryOption)
                        <option value="{{ $categoryOption->id }}">{{ $categoryOption->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="year" class="select lg:w-32">
                    @foreach (range((int) now()->year, (int) now()->year - 2) as $yearOption)
                        <option value="{{ $yearOption }}">{{ $yearOption }}</option>
                    @endforeach
                    <option value="all">All years</option>
                </select>
            </div>

            @if ($search !== '' || $status !== '' || $category !== '' || $dealership !== '' || $year !== (string) Setting::financialYear())
                <div class="flex items-center justify-between">
                    <p class="text-xs text-neutral-500">Filters are applied to the claim list.</p>
                    <button type="button" wire:click="clearFilters" class="btn-ghost btn-sm">
                        <x-ui.icon name="x" class="size-3.5" />
                        Clear filters
                    </button>
                </div>
            @endif
        </div>

        @if ($this->claims->isEmpty())
            <div class="p-5">
                <x-ui.empty-state icon="inbox" title="No claims found" description="Try adjusting the filters or search term." />
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Claim</th>
                            <th>Dealership</th>
                            <th>Activity</th>
                            <th>Event date</th>
                            <th class="text-right">Expenditure</th>
                            <th class="text-right">Reimbursement</th>
                            <th>Status</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->claims as $claim)
                            <tr wire:key="claim-{{ $claim->id }}">
                                <td class="whitespace-nowrap">
                                    <a href="{{ route('admin.claims.show', $claim) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $claim->reference }}</a>
                                    <div class="mt-0.5 text-xs text-neutral-400">{{ $claim->submitted_at?->format('d M Y') }}</div>
                                </td>
                                <td>
                                    <div class="max-w-[10rem] truncate text-neutral-700">{{ $claim->dealership->name }}</div>
                                    <div class="text-xs text-neutral-400">{{ $claim->dealership->code }}</div>
                                </td>
                                <td>
                                    <div class="max-w-[9rem] truncate text-neutral-700">{{ $claim->title }}</div>
                                    <div class="max-w-[9rem] truncate text-xs text-neutral-400">{{ $claim->category->name }}</div>
                                </td>
                                <td class="whitespace-nowrap text-xs text-neutral-500">{{ $claim->event_date->format('d M Y') }}</td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($claim->expenditure_cents) }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <div class="font-medium text-neutral-900">{{ Money::format($claim->approved_amount_cents ?? $claim->expected_reimbursement_cents) }}</div>
                                    <div class="text-xs text-neutral-400">{{ $claim->reimbursement_percentage }}%</div>
                                </td>
                                <td><x-ui.status-badge :status="$claim->status" /></td>
                                <td class="text-right">
                                    <a href="{{ route('admin.claims.show', $claim) }}" wire:navigate class="btn-secondary size-8 !px-0" aria-label="Open {{ $claim->reference }}">
                                        <x-ui.icon name="chevron-right" class="size-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-neutral-200 px-4 py-3">{{ $this->claims->links() }}</div>
        @endif
    </div>
</div>
