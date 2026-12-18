<?php

use App\Models\ActivityCategory;
use App\Models\ClaimDocument;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Activity categories')] class extends Component {
    public ?int $editingId = null;

    public array $form = [
        'name' => '',
        'description' => '',
        'reimbursement_percentage' => 50,
        'submission_window_days' => 45,
        'requires_invoice' => true,
        'requires_proof_of_payment' => true,
        'requires_photos' => false,
        'requires_screenshot' => false,
        'is_active' => true,
    ];

    #[Computed]
    public function categories()
    {
        return ActivityCategory::query()->withCount('claims')->orderBy('name')->get();
    }

    public function openCreate(): void
    {
        $this->editingId = null;
        $this->resetValidation();

        $this->form = [
            'name' => '',
            'description' => '',
            'reimbursement_percentage' => 50,
            'submission_window_days' => \App\Models\Setting::int('submission_window_days', 45),
            'requires_invoice' => true,
            'requires_proof_of_payment' => true,
            'requires_photos' => false,
            'requires_screenshot' => false,
            'is_active' => true,
        ];

        Flux::modal('category-form')->show();
    }

    public function openEdit(int $id): void
    {
        $category = ActivityCategory::query()->findOrFail($id);
        $this->editingId = $category->id;
        $this->resetValidation();

        $this->form = [
            'name' => $category->name,
            'description' => $category->description,
            'reimbursement_percentage' => $category->reimbursement_percentage,
            'submission_window_days' => $category->submission_window_days,
            'requires_invoice' => $category->requires_invoice,
            'requires_proof_of_payment' => $category->requires_proof_of_payment,
            'requires_photos' => $category->requires_photos,
            'requires_screenshot' => $category->requires_screenshot,
            'is_active' => $category->is_active,
        ];

        Flux::modal('category-form')->show();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'form.name' => ['required', 'string', 'max:80'],
            'form.description' => ['nullable', 'string', 'max:500'],
            'form.reimbursement_percentage' => ['required', 'integer', 'min:1', 'max:100'],
            'form.submission_window_days' => ['required', 'integer', 'min:1', 'max:365'],
            'form.requires_invoice' => ['boolean'],
            'form.requires_proof_of_payment' => ['boolean'],
            'form.requires_photos' => ['boolean'],
            'form.requires_screenshot' => ['boolean'],
            'form.is_active' => ['boolean'],
        ]);

        ActivityCategory::query()->updateOrCreate(
            ['id' => $this->editingId],
            [...$validated['form'], 'slug' => Str::slug($validated['form']['name'])],
        );

        Flux::modal('category-form')->close();
        unset($this->categories);

        Flux::toast(variant: 'success', text: $this->editingId ? 'Activity category updated.' : 'Activity category created.');
        $this->editingId = null;
    }

    public function toggleActive(int $id): void
    {
        $category = ActivityCategory::query()->findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);

        unset($this->categories);

        Flux::toast(variant: 'success', text: $category->name.' is now '.($category->is_active ? 'active' : 'inactive').'.');
    }

    public function delete(int $id): void
    {
        $category = ActivityCategory::query()->withCount('claims')->findOrFail($id);

        if ($category->claims_count > 0) {
            Flux::toast(variant: 'danger', text: 'This category has claims and cannot be deleted. Deactivate it instead.');

            return;
        }

        $category->delete();
        unset($this->categories);

        Flux::toast(variant: 'success', text: 'Activity category deleted.');
    }

    public function closeForm(): void
    {
        Flux::modal('category-form')->close();
    }
}; ?>

<div>
    <x-ui.page-header
        title="Activity categories"
        description="Configure which marketing activities qualify for reimbursement, the rate that applies and the documents required."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Activity categories']]"
    >
        <x-slot:actions>
            <button type="button" wire:click="openCreate" class="btn-primary">
                <x-ui.icon name="plus" class="size-4" />
                New category
            </button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-5">
        <x-ui.alert tone="info" icon="info">
            These rules are applied when a dealership submits a claim. Reimbursement percentages and submission windows are snapshotted onto each claim so historical records remain unchanged when settings change.
        </x-ui.alert>
    </div>

    <div class="card">
        @if ($this->categories->isEmpty())
            <div class="p-5">
                <x-ui.empty-state icon="tags" title="No activity categories" description="Create a category to start accepting claims." />
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th class="text-center">Reimbursement</th>
                            <th class="text-center">Deadline</th>
                            <th>Required documents</th>
                            <th class="text-center">Claims</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->categories as $category)
                            <tr wire:key="category-{{ $category->id }}">
                                <td>
                                    <div class="font-medium text-neutral-900">{{ $category->name }}</div>
                                    <div class="max-w-sm truncate text-xs text-neutral-400">{{ $category->description }}</div>
                                </td>
                                <td class="text-center">
                                    <span class="inline-flex rounded-md bg-neutral-100 px-2 py-1 text-xs font-semibold text-neutral-800">{{ $category->reimbursement_percentage }}%</span>
                                </td>
                                <td class="whitespace-nowrap text-center text-xs text-neutral-500">Within {{ $category->submission_window_days }} days</td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($category->requiredDocumentLabels() as $label)
                                            <span class="inline-flex rounded-full border border-neutral-200 px-2 py-0.5 text-[10px] font-medium text-neutral-600">{{ $label }}</span>
                                        @empty
                                            <span class="text-xs text-neutral-400">None</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="text-center text-sm text-neutral-600">{{ $category->claims_count }}</td>
                                <td>
                                    <span class="inline-flex items-center gap-1.5 text-xs {{ $category->is_active ? 'text-emerald-700' : 'text-neutral-500' }}">
                                        <span class="size-1.5 rounded-full {{ $category->is_active ? 'bg-emerald-500' : 'bg-neutral-400' }}"></span>
                                        {{ $category->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <button type="button" wire:click="openEdit({{ $category->id }})" class="btn-ghost btn-sm" title="Edit category">
                                            <x-ui.icon name="settings" class="size-3.5" />
                                        </button>
                                        <button type="button" wire:click="toggleActive({{ $category->id }})" class="btn-ghost btn-sm" title="{{ $category->is_active ? 'Deactivate' : 'Activate' }}">
                                            <x-ui.icon name="{{ $category->is_active ? 'x-circle' : 'check-circle' }}" class="size-3.5" />
                                        </button>
                                        <button type="button" wire:click="delete({{ $category->id }})" wire:confirm="Delete {{ $category->name }}? Categories with claims cannot be deleted." class="btn-ghost btn-sm" title="Delete category">
                                            <x-ui.icon name="x" class="size-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <flux:modal name="category-form" class="md:w-[34rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">{{ $editingId ? 'Edit activity category' : 'New activity category' }}</h2>
                <p class="mt-1 text-sm text-neutral-500">Define the reimbursement rule and evidence required for claims in this category.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label">Category name <span class="text-red-500">*</span></label>
                    <input type="text" wire:model="form.name" class="input" placeholder="e.g. Golf Day">
                    @error('form.name') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="label">Description</label>
                    <textarea wire:model="form.description" rows="2" class="textarea" placeholder="What activities fall into this category?"></textarea>
                    @error('form.description') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label">Reimbursement percentage <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <input type="number" min="1" max="100" wire:model="form.reimbursement_percentage" class="input pr-8">
                        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-neutral-400">%</span>
                    </div>
                    @error('form.reimbursement_percentage') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label">Submission deadline <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <input type="number" min="1" max="365" wire:model="form.submission_window_days" class="input pr-14">
                        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-neutral-400">days</span>
                    </div>
                    @error('form.submission_window_days') <p class="error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="rounded-lg border border-neutral-200 p-4">
                <p class="text-xs font-medium uppercase tracking-wide text-neutral-500">Required supporting documents</p>

                <div class="mt-3 grid gap-2.5 sm:grid-cols-2">
                    @foreach ([
                        'requires_invoice' => 'Supplier invoice',
                        'requires_proof_of_payment' => 'Proof of payment',
                        'requires_photos' => 'Event photographs',
                        'requires_screenshot' => 'Digital screenshot',
                    ] as $field => $label)
                        <label class="flex items-center gap-2 text-sm text-neutral-700">
                            <input type="checkbox" wire:model="form.{{ $field }}" class="size-4 rounded border-neutral-300 text-neutral-900 focus:ring-neutral-900">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-neutral-700">
                <input type="checkbox" wire:model="form.is_active" class="size-4 rounded border-neutral-300 text-neutral-900 focus:ring-neutral-900">
                Active and available for new claims
            </label>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeForm" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="save" class="btn-primary">{{ $editingId ? 'Save changes' : 'Create category' }}</button>
            </div>
        </div>
    </flux:modal>
</div>
