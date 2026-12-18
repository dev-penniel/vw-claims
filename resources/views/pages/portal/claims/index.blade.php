<?php

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('My claims')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $status = '';

    #[Url(history: true)]
    public string $category = '';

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
        $this->resetPage();
    }

    #[Computed]
    public function claims()
    {
        $query = auth()->user()->dealership->claims()
            ->with('category')
            ->latest('submitted_at');

        if ($this->search !== '') {
            $query->where(function ($query) {
                $query->where('reference', 'like', '%'.$this->search.'%')
                    ->orWhere('title', 'like', '%'.$this->search.'%')
                    ->orWhere('supplier_name', 'like', '%'.$this->search.'%');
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

        return $query->paginate(10);
    }

    #[Computed]
    public function counts(): array
    {
        $claims = auth()->user()->dealership->claims()->get(['id', 'status']);

        return [
            'all' => $claims->count(),
            'pending' => $claims->filter(fn (Claim $claim) => $claim->status->isPending())->count(),
            'info_requested' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::InfoRequested)->count(),
            'approved' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Approved)->count(),
            'rejected' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Rejected)->count(),
            'paid' => $claims->filter(fn (Claim $claim) => $claim->status === ClaimStatus::Paid)->count(),
        ];
    }
}; ?>

<div>
    <x-ui.page-header
        title="My claims"
        description="Track every marketing fund claim submitted by your dealership."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('portal.dashboard')], ['label' => 'My claims']]"
    >
        <x-slot:actions>
            <a href="{{ route('portal.claims.export', array_filter(['search' => $search, 'status' => $status])) }}" class="btn-secondary">
                <x-ui.icon name="download" class="size-4" />
                Export CSV
            </a>
            <a href="{{ route('portal.claims.create') }}" wire:navigate class="btn-primary">
                <x-ui.icon name="plus" class="size-4" />
                Submit a claim
            </a>
        </x-slot:actions>
    </x-ui.page-header>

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
        <div class="flex flex-col gap-3 border-b border-neutral-200 p-4 md:flex-row md:items-center md:justify-between">
            <div class="flex flex-1 flex-col gap-2 sm:flex-row">
                <div class="relative flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-neutral-400">
                        <x-ui.icon name="search" class="size-4" />
                    </span>
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search reference, activity or supplier..."
                        class="input pl-9"
                    >
                </div>

                <select wire:model.live="category" class="select sm:w-52">
                    <option value="">All categories</option>
                    @foreach (\App\Models\ActivityCategory::query()->where('is_active', true)->orderBy('name')->get() as $activityCategory)
                        <option value="{{ $activityCategory->id }}">{{ $activityCategory->name }}</option>
                    @endforeach
                </select>
            </div>

            @if ($search !== '' || $status !== '' || $category !== '')
                <button type="button" wire:click="clearFilters" class="btn-ghost btn-sm self-start md:self-auto">
                    <x-ui.icon name="x" class="size-3.5" />
                    Clear filters
                </button>
            @endif
        </div>

        @if ($this->claims->isEmpty())
            <div class="p-5">
                <x-ui.empty-state
                    icon="file-text"
                    :title="$search !== '' || $status !== '' || $category !== '' ? 'No claims match these filters' : 'No claims submitted yet'"
                    :description="$search !== '' || $status !== '' || $category !== '' ? 'Try a different search term or clear the filters.' : 'Submit your first marketing activity claim to get started.'"
                >
                    <x-slot:action>
                        @if ($search !== '' || $status !== '' || $category !== '')
                            <button type="button" wire:click="clearFilters" class="btn-secondary">Clear filters</button>
                        @else
                            <a href="{{ route('portal.claims.create') }}" wire:navigate class="btn-primary">Submit a claim</a>
                        @endif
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
                                <td>
                                    <a href="{{ route('portal.claims.show', $claim) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $claim->reference }}</a>
                                    <div class="mt-0.5 text-xs text-neutral-400">Submitted {{ $claim->submitted_at?->format('d M Y') }}</div>
                                </td>
                                <td>
                                    <div class="max-w-[16rem] truncate font-medium text-neutral-700">{{ $claim->title }}</div>
                                    <div class="text-xs text-neutral-400">{{ $claim->category->name }}</div>
                                </td>
                                <td class="whitespace-nowrap text-xs text-neutral-500">{{ $claim->event_date->format('d M Y') }}</td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">{{ Money::format($claim->expenditure_cents) }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <div class="font-medium text-neutral-900">{{ Money::format($claim->approved_amount_cents ?? $claim->expected_reimbursement_cents) }}</div>
                                    <div class="text-xs text-neutral-400">{{ $claim->reimbursement_percentage }}%</div>
                                </td>
                                <td><x-ui.status-badge :status="$claim->status" /></td>
                                <td class="text-right">
                                    <a href="{{ route('portal.claims.show', $claim) }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-medium text-neutral-600 hover:text-neutral-900">
                                        View
                                        <x-ui.icon name="chevron-right" class="size-3.5" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-neutral-200 px-4 py-3">
                {{ $this->claims->links() }}
            </div>
        @endif
    </div>
</div>
