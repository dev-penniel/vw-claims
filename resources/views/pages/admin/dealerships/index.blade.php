<?php

use App\Enums\ClaimStatus;
use App\Models\BudgetAllocation;
use App\Models\Dealership;
use App\Models\Setting;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Dealerships')] class extends Component {
    use WithPagination;

    #[Url(as: 'q', history: true)]
    public string $search = '';

    #[Url(history: true)]
    public string $province = '';

    #[Url(history: true)]
    public string $state = '';

    public int $year;

    public ?int $editingId = null;

    public array $form = [
        'code' => '',
        'name' => '',
        'city' => '',
        'province' => 'Gauteng',
        'region' => '',
        'contact_name' => '',
        'contact_email' => '',
        'contact_phone' => '',
        'is_active' => true,
    ];

    public array $allocationForm = [
        'dealership_id' => null,
        'dealership_name' => '',
        'allocated' => '',
    ];

    public function mount(): void
    {
        $this->year = Setting::financialYear();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingProvince(): void
    {
        $this->resetPage();
    }

    public function updatingState(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function dealerships()
    {
        return Dealership::query()
            ->with(['allocations' => fn ($query) => $query->where('year', $this->year)])
            ->withSum(['claims as approved_spend' => fn ($query) => $query->forYear($this->year)->approved()], 'expenditure_cents')
            ->withSum(['claims as pending_spend' => fn ($query) => $query->forYear($this->year)->pending()], 'expenditure_cents')
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('code', 'like', '%'.$this->search.'%')
                        ->orWhere('city', 'like', '%'.$this->search.'%')
                        ->orWhere('contact_name', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->province !== '', fn ($query) => $query->where('province', $this->province))
            ->when($this->state === 'active', fn ($query) => $query->where('is_active', true))
            ->when($this->state === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(15);
    }

    #[Computed]
    public function totals(): array
    {
        return [
            'count' => Dealership::query()->count(),
            'active' => Dealership::query()->where('is_active', true)->count(),
            'allocated' => (int) BudgetAllocation::query()->where('year', $this->year)->sum('allocated_cents'),
            'missing_allocations' => Dealership::query()->whereDoesntHave('allocations', fn ($query) => $query->where('year', $this->year))->count(),
        ];
    }

    public function openCreate(): void
    {
        $this->editingId = null;
        $this->resetValidation();

        $this->form = [
            'code' => 'VW-'.str_pad((string) (Dealership::query()->max('id') + 1), 3, '0', STR_PAD_LEFT),
            'name' => '',
            'city' => '',
            'province' => 'Gauteng',
            'region' => '',
            'contact_name' => '',
            'contact_email' => '',
            'contact_phone' => '',
            'is_active' => true,
        ];

        Flux::modal('dealership-form')->show();
    }

    public function openEdit(int $id): void
    {
        $dealership = Dealership::query()->findOrFail($id);
        $this->editingId = $dealership->id;
        $this->resetValidation();

        $this->form = [
            'code' => $dealership->code,
            'name' => $dealership->name,
            'city' => $dealership->city,
            'province' => $dealership->province,
            'region' => $dealership->region,
            'contact_name' => $dealership->contact_name,
            'contact_email' => $dealership->contact_email,
            'contact_phone' => $dealership->contact_phone,
            'is_active' => $dealership->is_active,
        ];

        Flux::modal('dealership-form')->show();
    }

    public function saveDealership(): void
    {
        $validated = $this->validate([
            'form.code' => ['required', 'string', 'max:20', 'unique:dealerships,code'.($this->editingId ? ','.$this->editingId : '')],
            'form.name' => ['required', 'string', 'max:120'],
            'form.city' => ['required', 'string', 'max:80'],
            'form.province' => ['required', 'string', 'max:80'],
            'form.region' => ['nullable', 'string', 'max:80'],
            'form.contact_name' => ['required', 'string', 'max:120'],
            'form.contact_email' => ['required', 'email', 'max:150'],
            'form.contact_phone' => ['nullable', 'string', 'max:40'],
            'form.is_active' => ['boolean'],
        ]);

        $dealership = Dealership::query()->updateOrCreate(
            ['id' => $this->editingId],
            [
                ...$validated['form'],
                'slug' => Str::slug($validated['form']['name']).'-'.Str::lower($validated['form']['code']),
            ],
        );

        Flux::modal('dealership-form')->close();
        unset($this->dealerships, $this->totals);

        Flux::toast(variant: 'success', text: $this->editingId ? 'Dealership updated.' : 'Dealership created.');
        $this->editingId = null;
    }

    public function openAllocation(int $id): void
    {
        $dealership = Dealership::query()->findOrFail($id);
        $allocation = $dealership->allocations()->where('year', $this->year)->first();

        $this->allocationForm = [
            'dealership_id' => $dealership->id,
            'dealership_name' => $dealership->name,
            'allocated' => Money::toRand($allocation?->allocated_cents ?? Setting::int('default_annual_budget_cents', 10_000_000)),
        ];

        $this->resetValidation();
        Flux::modal('allocation-form')->show();
    }

    public function saveAllocation(): void
    {
        $validated = $this->validate([
            'allocationForm.allocated' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);

        $dealership = Dealership::query()->findOrFail($this->allocationForm['dealership_id']);

        BudgetAllocation::query()->updateOrCreate(
            ['dealership_id' => $dealership->id, 'year' => $this->year],
            [
                'allocated_cents' => Money::toCents($validated['allocationForm']['allocated']),
                'notes' => 'Annual marketing fund allocation.',
            ],
        );

        Flux::modal('allocation-form')->close();
        unset($this->dealerships, $this->totals);

        Flux::toast(variant: 'success', text: $this->year.' allocation updated for '.$dealership->name.'.');
    }

    public function applyDefaultAllocations(): void
    {
        $default = Setting::int('default_annual_budget_cents', 10_000_000);
        $created = 0;

        Dealership::query()
            ->whereDoesntHave('allocations', fn ($query) => $query->where('year', $this->year))
            ->get()
            ->each(function (Dealership $dealership) use ($default, &$created) {
                BudgetAllocation::query()->create([
                    'dealership_id' => $dealership->id,
                    'year' => $this->year,
                    'allocated_cents' => $default,
                    'notes' => 'Default annual allocation applied by administrator.',
                ]);

                $created++;
            });

        unset($this->dealerships, $this->totals);

        Flux::toast(variant: 'success', text: $created.' dealership allocation(s) created for '.$this->year.'.');
    }

    public function toggleActive(int $id): void
    {
        $dealership = Dealership::query()->findOrFail($id);
        $dealership->update(['is_active' => ! $dealership->is_active]);

        unset($this->dealerships, $this->totals);

        Flux::toast(variant: 'success', text: $dealership->name.' is now '.($dealership->is_active ? 'active' : 'inactive').'.');
    }

    public function closeDealershipForm(): void
    {
        Flux::modal('dealership-form')->close();
    }

    public function closeAllocationForm(): void
    {
        Flux::modal('allocation-form')->close();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Dealerships"
        :description="'Manage the '.$this->totals['count'].' dealerships in the VWSA marketing fund programme.'"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Dealerships']]"
    >
        <x-slot:actions>
            @if ($this->totals['missing_allocations'] > 0)
                <button type="button" wire:click="applyDefaultAllocations" wire:confirm="Apply the default allocation to {{ $this->totals['missing_allocations'] }} dealership(s) without a {{ $year }} allocation?" class="btn-secondary">
                    <x-ui.icon name="sparkles" class="size-4" />
                    Allocate missing
                </button>
            @endif
            <button type="button" wire:click="openCreate" class="btn-primary">
                <x-ui.icon name="plus" class="size-4" />
                New dealership
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-lg border border-neutral-200 bg-white px-4 py-3">
            <p class="text-xs text-neutral-500">Dealerships</p>
            <p class="mt-1 text-lg font-semibold text-neutral-900">{{ $this->totals['count'] }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white px-4 py-3">
            <p class="text-xs text-neutral-500">Active</p>
            <p class="mt-1 text-lg font-semibold text-neutral-900">{{ $this->totals['active'] }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white px-4 py-3">
            <p class="text-xs text-neutral-500">{{ $year }} allocated</p>
            <p class="mt-1 text-lg font-semibold text-neutral-900">{{ Money::format($this->totals['allocated']) }}</p>
        </div>
        <div class="rounded-lg border border-neutral-200 bg-white px-4 py-3">
            <p class="text-xs text-neutral-500">Missing allocations</p>
            <p class="mt-1 text-lg font-semibold {{ $this->totals['missing_allocations'] > 0 ? 'text-amber-600' : 'text-neutral-900' }}">{{ $this->totals['missing_allocations'] }}</p>
        </div>
    </div>

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-neutral-200 p-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-1 flex-col gap-2 sm:flex-row">
                <div class="relative flex-1">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-neutral-400">
                        <x-ui.icon name="search" class="size-4" />
                    </span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search dealership, code, city or contact..." class="input pl-9">
                </div>

                <select wire:model.live="province" class="select sm:w-44">
                    <option value="">All provinces</option>
                    @foreach (['Gauteng', 'Western Cape', 'KwaZulu-Natal', 'Eastern Cape', 'Free State', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape'] as $provinceOption)
                        <option value="{{ $provinceOption }}">{{ $provinceOption }}</option>
                    @endforeach
                </select>

                <select wire:model.live="state" class="select sm:w-40">
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <p class="text-xs text-neutral-500">Showing {{ $this->dealerships->firstItem() ?? 0 }}–{{ $this->dealerships->lastItem() ?? 0 }} of {{ $this->dealerships->total() }}</p>
        </div>

        @if ($this->dealerships->isEmpty())
            <div class="p-5">
                <x-ui.empty-state icon="building-2" title="No dealerships found" description="Try a different search or add a new dealership." />
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Dealership</th>
                            <th>Contact</th>
                            <th class="text-right">Allocation {{ $year }}</th>
                            <th class="text-right">Approved spend</th>
                            <th class="text-right">Remaining</th>
                            <th class="w-36">Utilisation</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->dealerships as $dealership)
                            @php
                                $allocation = (int) ($dealership->allocations->first()?->allocated_cents ?? 0);
                                $approved = (int) ($dealership->approved_spend ?? 0);
                                $pending = (int) ($dealership->pending_spend ?? 0);
                                $remaining = $allocation - $approved - $pending;
                                $utilisation = $allocation > 0 ? round((($approved + $pending) / $allocation) * 100, 1) : 0;
                            @endphp

                            <tr wire:key="dealership-{{ $dealership->id }}">
                                <td>
                                    <a href="{{ route('admin.dealerships.show', $dealership) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $dealership->name }}</a>
                                    <div class="mt-0.5 text-xs text-neutral-400">{{ $dealership->code }} · {{ $dealership->city }}, {{ $dealership->province }}</div>
                                </td>
                                <td class="hidden lg:table-cell">
                                    <div class="text-neutral-700">{{ $dealership->contact_name }}</div>
                                    <div class="text-xs text-neutral-400">{{ $dealership->contact_email }}</div>
                                </td>
                                <td class="whitespace-nowrap text-right font-medium text-neutral-900">
                                    {{ $allocation > 0 ? Money::format($allocation) : 'Not allocated' }}
                                </td>
                                <td class="whitespace-nowrap text-right text-neutral-700">{{ Money::format($approved) }}</td>
                                <td class="whitespace-nowrap text-right font-medium {{ $remaining < 0 ? 'text-red-600' : 'text-neutral-900' }}">{{ Money::format($remaining) }}</td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1"><x-ui.progress :percent="$utilisation" /></div>
                                        <span class="w-9 text-right text-xs text-neutral-500">{{ $utilisation }}%</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="inline-flex items-center gap-1.5 text-xs {{ $dealership->is_active ? 'text-emerald-700' : 'text-neutral-500' }}">
                                        <span class="size-1.5 rounded-full {{ $dealership->is_active ? 'bg-emerald-500' : 'bg-neutral-400' }}"></span>
                                        {{ $dealership->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" wire:click="openAllocation({{ $dealership->id }})" class="btn-ghost btn-sm" title="Manage budget">
                                            <x-ui.icon name="wallet" class="size-3.5" />
                                        </button>
                                        <button type="button" wire:click="openEdit({{ $dealership->id }})" class="btn-ghost btn-sm" title="Edit dealership">
                                            <x-ui.icon name="settings" class="size-3.5" />
                                        </button>
                                        <button type="button" wire:click="toggleActive({{ $dealership->id }})" class="btn-ghost btn-sm" title="{{ $dealership->is_active ? 'Deactivate' : 'Activate' }}">
                                            <x-ui.icon name="{{ $dealership->is_active ? 'x-circle' : 'check-circle' }}" class="size-3.5" />
                                        </button>
                                        <a href="{{ route('admin.dealerships.show', $dealership) }}" wire:navigate class="btn-ghost btn-sm" title="View profile">
                                            <x-ui.icon name="arrow-right" class="size-3.5" />
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-neutral-200 px-4 py-3">{{ $this->dealerships->links() }}</div>
        @endif
    </div>

    <flux:modal name="dealership-form" class="md:w-[36rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">{{ $editingId ? 'Edit dealership' : 'New dealership' }}</h2>
                <p class="mt-1 text-sm text-neutral-500">Dealership profile and marketing contact details.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">Dealership code <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="form.code" class="input" placeholder="VW-121">
                    @error('form.code') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Dealership name <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="form.name" class="input" placeholder="Sandton Volkswagen">
                    @error('form.name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">City <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="form.city" class="input" placeholder="Sandton">
                    @error('form.city') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Province <span class="text-red-500">*</span></label>
                    <select wire:model="form.province" class="select">
                        @foreach (['Gauteng', 'Western Cape', 'KwaZulu-Natal', 'Eastern Cape', 'Free State', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape'] as $provinceOption)
                            <option value="{{ $provinceOption }}">{{ $provinceOption }}</option>
                        @endforeach
                    </select>
                    @error('form.province') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Region</label>
                    <input type="text" wire:model="form.region" class="input" placeholder="Johannesburg North">
                    @error('form.region') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Contact name <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="form.contact_name" class="input" placeholder="Lerato Mokoena">
                    @error('form.contact_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Contact email <span class="text-red-500">*</span></label>
                    <input type="email" wire:model="form.contact_email" class="input" placeholder="marketing@dealer.co.za">
                    @error('form.contact_email') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Contact phone</label>
                    <input type="text" wire:model="form.contact_phone" class="input" placeholder="+27 11 000 0000">
                    @error('form.contact_phone') <p class="error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm text-neutral-700 sm:col-span-2">
                    <input type="checkbox" wire:model="form.is_active" class="size-4 rounded border-neutral-300 text-neutral-900 focus:ring-neutral-900">
                    Active dealership
                </label>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeDealershipForm" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="saveDealership" class="btn-primary">
                    {{ $editingId ? 'Save changes' : 'Create dealership' }}
                </button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="allocation-form" class="md:w-[28rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Manage annual budget</h2>
                <p class="mt-1 text-sm text-neutral-500">{{ $allocationForm['dealership_name'] }} · {{ $year }}</p>
            </div>

            <div>
                <label class="label">Annual allocation (ZAR) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                    <input type="number" step="0.01" min="0" wire:model="allocationForm.allocated" class="input pl-8">
                </div>
                @error('allocationForm.allocated') <p class="error">{{ $message }}</p> @enderror
                <p class="help">Allocation applies to the {{ $year }} financial year.</p>
            </div>

            @if ($allocationForm['dealership_id'])
                @php($detail = \App\Models\Dealership::query()->find($allocationForm['dealership_id']))
                @if ($detail)
                    <div class="rounded-lg border border-neutral-200 bg-neutral-50 p-3 text-xs text-neutral-600">
                        <div class="flex justify-between py-0.5"><span>Approved expenditure</span><span class="font-medium">{{ Money::format($detail->approvedExpenditureCents($year)) }}</span></div>
                        <div class="flex justify-between py-0.5"><span>Pending claims</span><span class="font-medium">{{ Money::format($detail->committedExpenditureCents($year)) }}</span></div>
                    </div>
                @endif
            @endif

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeAllocationForm" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="saveAllocation" class="btn-primary">Save allocation</button>
            </div>
        </div>
    </flux:modal>
</div>
