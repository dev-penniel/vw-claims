<?php

use App\Models\ActivityCategory;
use App\Models\ClaimDocument;
use App\Models\Setting;
use App\Services\ClaimService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Submit a claim')] class extends Component {
    use WithFileUploads;

    public array $data = [
        'activity_category_id' => '',
        'title' => '',
        'description' => '',
        'event_date' => '',
        'supplier_name' => '',
        'supplier_contact' => '',
        'expenditure' => '',
    ];

    public $invoice;

    public $proofOfPayment;

    public array $photos = [];

    public $screenshot;

    public function mount(): void
    {
        $this->data['event_date'] = today()->toDateString();
    }

    #[Computed]
    public function categories()
    {
        return ActivityCategory::query()->where('is_active', true)->orderBy('name')->get();
    }

    #[Computed]
    public function selectedCategory(): ?ActivityCategory
    {
        if (! $this->data['activity_category_id']) {
            return null;
        }

        return $this->categories->firstWhere('id', (int) $this->data['activity_category_id']);
    }

    #[Computed]
    public function expectedReimbursement(): int
    {
        $category = $this->selectedCategory;

        if (! $category) {
            return 0;
        }

        $cents = Money::toCents($this->data['expenditure']);

        return (int) round($cents * $category->reimbursement_percentage / 100);
    }

    #[Computed]
    public function maxClaim(): int
    {
        return Setting::int('max_claim_cents', 15_000_000);
    }

    public function removeUpload(string $field): void
    {
        if ($field === 'photos') {
            $this->photos = [];

            return;
        }

        $this->{$field} = null;
    }

    public function submit(ClaimService $claims): void
    {
        $validated = $this->validate([
            'data.activity_category_id' => ['required', 'exists:activity_categories,id'],
            'data.title' => ['required', 'string', 'max:120'],
            'data.description' => ['nullable', 'string', 'max:2000'],
            'data.event_date' => ['required', 'date', 'before_or_equal:today'],
            'data.supplier_name' => ['required', 'string', 'max:150'],
            'data.supplier_contact' => ['nullable', 'string', 'max:150'],
            'data.expenditure' => ['required', 'numeric', 'min:1', 'max:'.Money::toRand($this->maxClaim)],
            'invoice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'proofOfPayment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:10240'],
            'screenshot' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
        ], [
            'data.activity_category_id.required' => 'Select the marketing activity category.',
            'data.event_date.before_or_equal' => 'The activity date cannot be in the future.',
            'data.expenditure.max' => 'The claim value may not exceed '.Money::format($this->maxClaim).'.',
        ]);

        $documents = [];

        if ($this->invoice) {
            $documents[] = ['type' => ClaimDocument::TYPE_INVOICE, 'file' => $this->invoice];
        }

        if ($this->proofOfPayment) {
            $documents[] = ['type' => ClaimDocument::TYPE_PROOF_OF_PAYMENT, 'file' => $this->proofOfPayment];
        }

        foreach ($this->photos as $photo) {
            $documents[] = ['type' => ClaimDocument::TYPE_PHOTO, 'file' => $photo];
        }

        if ($this->screenshot) {
            $documents[] = ['type' => ClaimDocument::TYPE_SCREENSHOT, 'file' => $this->screenshot];
        }

        try {
            $claim = $claims->submit(
                auth()->user()->dealership,
                auth()->user(),
                [
                    ...$this->data,
                    'expenditure_cents' => Money::toCents($this->data['expenditure']),
                ],
                $documents,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            Flux::toast(variant: 'danger', text: 'Please review the highlighted fields.');

            return;
        }

        Flux::toast(variant: 'success', text: 'Claim submitted. VWSA has been notified.');

        $this->redirect(route('portal.claims.show', $claim), navigate: true);
    }
}; ?>

<div class="mx-auto max-w-6xl">
    <x-ui.page-header
        title="Submit a marketing claim"
        description="Capture the activity, expenditure and supporting documents. VWSA will review the claim and respond with a decision."
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('portal.dashboard')], ['label' => 'My claims', 'url' => route('portal.claims.index')], ['label' => 'New claim']]"
    />

    <form wire:submit="submit" class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="space-y-5">
            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="briefcase" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Activity details</h2>
                            <p class="section-subtitle">What marketing activity was delivered?</p>
                        </div>
                    </div>
                </div>

                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="category" class="label">Marketing activity category <span class="text-red-500">*</span></label>
                        <select id="category" wire:model.live="data.activity_category_id" class="select">
                            <option value="">Select a category</option>
                            @foreach ($this->categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }} — {{ $category->reimbursement_percentage }}% reimbursement</option>
                            @endforeach
                        </select>
                        @error('data.activity_category_id') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="title" class="label">Claim / activity title <span class="text-red-500">*</span></label>
                        <input id="title" type="text" wire:model="data.title" class="input" placeholder="e.g. Annual dealer golf day" maxlength="120">
                        @error('data.title') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="event_date" class="label">Activity date <span class="text-red-500">*</span></label>
                        <input id="event_date" type="date" wire:model="data.event_date" class="input" max="{{ today()->toDateString() }}">
                        @error('data.event_date') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">The date the marketing activity took place.</p>
                    </div>

                    <div>
                        <label for="supplier_name" class="label">Supplier / vendor <span class="text-red-500">*</span></label>
                        <input id="supplier_name" type="text" wire:model="data.supplier_name" class="input" placeholder="e.g. Corporate Events SA" maxlength="150">
                        @error('data.supplier_name') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="supplier_contact" class="label">Supplier contact (optional)</label>
                        <input id="supplier_contact" type="text" wire:model="data.supplier_contact" class="input" placeholder="Email or phone number" maxlength="150">
                        @error('data.supplier_contact') <p class="error">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="description" class="label">Activity description</label>
                        <textarea id="description" wire:model="data.description" rows="4" class="textarea" placeholder="Describe the activity, audience and how it supported the Volkswagen brand." maxlength="2000"></textarea>
                        @error('data.description') <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="receipt" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Expenditure</h2>
                            <p class="section-subtitle">What did the dealership spend?</p>
                        </div>
                    </div>
                </div>

                <div class="card-body grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="expenditure" class="label">Total expenditure (ZAR) <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                            <input id="expenditure" type="number" step="0.01" min="1" wire:model.live.debounce.300ms="data.expenditure" class="input pl-8" placeholder="0.00">
                        </div>
                        @error('data.expenditure') <p class="error">{{ $message }}</p> @enderror
                        <p class="help">Maximum claim value: {{ Money::format($this->maxClaim) }}.</p>
                    </div>

                    <div>
                        <label class="label">Reimbursement calculation</label>
                        <div class="rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-neutral-500">Configured rate</span>
                                <span class="font-medium text-neutral-900">{{ $this->selectedCategory?->reimbursement_percentage ?? 0 }}%</span>
                            </div>
                            <div class="mt-1 flex items-center justify-between text-sm">
                                <span class="text-neutral-500">Expected reimbursement</span>
                                <span class="font-semibold text-neutral-900">{{ Money::format($this->expectedReimbursement) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                            <x-ui.icon name="paperclip" class="size-4" />
                        </span>
                        <div>
                            <h2 class="section-title">Supporting documents</h2>
                            <p class="section-subtitle">PDF, JPG or PNG up to 10 MB per file.</p>
                        </div>
                    </div>
                </div>

                <div class="card-body space-y-4">
                    @error('documents') <x-ui.alert tone="danger" icon="alert-circle">{{ $message }}</x-ui.alert> @enderror

                    @php($required = $this->selectedCategory?->requiredDocumentTypes() ?? [])

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-lg border border-neutral-200 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <label for="invoice" class="text-sm font-medium text-neutral-800">Supplier invoice</label>
                                @if (in_array(\App\Models\ClaimDocument::TYPE_INVOICE, $required, true))
                                    <span class="rounded-full bg-neutral-900 px-2 py-0.5 text-[10px] font-medium text-white">Required</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-neutral-500">The invoice issued by the supplier.</p>
                            <input id="invoice" type="file" wire:model="invoice" accept=".pdf,.jpg,.jpeg,.png" class="mt-3 block w-full text-xs text-neutral-500 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-neutral-800">
                            @error('invoice') <p class="error">{{ $message }}</p> @enderror
                            @if ($invoice)
                                <div class="mt-2 flex items-center justify-between gap-2 rounded-md bg-neutral-50 px-2.5 py-1.5 text-xs">
                                    <span class="truncate text-neutral-600">{{ $invoice->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removeUpload('invoice')" class="text-neutral-400 hover:text-red-600"><x-ui.icon name="x" class="size-3.5" /></button>
                                </div>
                            @endif
                            <div wire:loading wire:target="invoice" class="mt-2 text-xs text-neutral-500">Uploading...</div>
                        </div>

                        <div class="rounded-lg border border-neutral-200 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <label for="proof" class="text-sm font-medium text-neutral-800">Proof of payment</label>
                                @if (in_array(\App\Models\ClaimDocument::TYPE_PROOF_OF_PAYMENT, $required, true))
                                    <span class="rounded-full bg-neutral-900 px-2 py-0.5 text-[10px] font-medium text-white">Required</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-neutral-500">Bank confirmation or payment advice.</p>
                            <input id="proof" type="file" wire:model="proofOfPayment" accept=".pdf,.jpg,.jpeg,.png" class="mt-3 block w-full text-xs text-neutral-500 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-neutral-800">
                            @error('proofOfPayment') <p class="error">{{ $message }}</p> @enderror
                            @if ($proofOfPayment)
                                <div class="mt-2 flex items-center justify-between gap-2 rounded-md bg-neutral-50 px-2.5 py-1.5 text-xs">
                                    <span class="truncate text-neutral-600">{{ $proofOfPayment->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removeUpload('proofOfPayment')" class="text-neutral-400 hover:text-red-600"><x-ui.icon name="x" class="size-3.5" /></button>
                                </div>
                            @endif
                            <div wire:loading wire:target="proofOfPayment" class="mt-2 text-xs text-neutral-500">Uploading...</div>
                        </div>

                        <div class="rounded-lg border border-neutral-200 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <label for="photos" class="text-sm font-medium text-neutral-800">Event photographs</label>
                                @if (in_array(\App\Models\ClaimDocument::TYPE_PHOTO, $required, true))
                                    <span class="rounded-full bg-neutral-900 px-2 py-0.5 text-[10px] font-medium text-white">Required</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-neutral-500">Up to 6 photographs of the activity.</p>
                            <input id="photos" type="file" wire:model="photos" accept=".jpg,.jpeg,.png" multiple class="mt-3 block w-full text-xs text-neutral-500 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-neutral-800">
                            @error('photos') <p class="error">{{ $message }}</p> @enderror
                            @error('photos.*') <p class="error">{{ $message }}</p> @enderror
                            @if (count($photos))
                                <div class="mt-2 space-y-1">
                                    @foreach ($photos as $photo)
                                        <div class="truncate rounded-md bg-neutral-50 px-2.5 py-1.5 text-xs text-neutral-600">{{ $photo->getClientOriginalName() }}</div>
                                    @endforeach
                                </div>
                            @endif
                            <div wire:loading wire:target="photos" class="mt-2 text-xs text-neutral-500">Uploading...</div>
                        </div>

                        <div class="rounded-lg border border-neutral-200 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <label for="screenshot" class="text-sm font-medium text-neutral-800">Digital screenshot</label>
                                @if (in_array(\App\Models\ClaimDocument::TYPE_SCREENSHOT, $required, true))
                                    <span class="rounded-full bg-neutral-900 px-2 py-0.5 text-[10px] font-medium text-white">Required</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-neutral-500">Screenshot of the digital advertisement or placement.</p>
                            <input id="screenshot" type="file" wire:model="screenshot" accept=".jpg,.jpeg,.png" class="mt-3 block w-full text-xs text-neutral-500 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white hover:file:bg-neutral-800">
                            @error('screenshot') <p class="error">{{ $message }}</p> @enderror
                            @if ($screenshot)
                                <div class="mt-2 flex items-center justify-between gap-2 rounded-md bg-neutral-50 px-2.5 py-1.5 text-xs">
                                    <span class="truncate text-neutral-600">{{ $screenshot->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removeUpload('screenshot')" class="text-neutral-400 hover:text-red-600"><x-ui.icon name="x" class="size-3.5" /></button>
                                </div>
                            @endif
                            <div wire:loading wire:target="screenshot" class="mt-2 text-xs text-neutral-500">Uploading...</div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="space-y-5 lg:sticky lg:top-24">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Claim summary</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Category</span>
                        <span class="text-right font-medium text-neutral-900">{{ $this->selectedCategory?->name ?? 'Not selected' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Expenditure</span>
                        <span class="font-medium text-neutral-900">{{ $this->data['expenditure'] !== '' ? Money::format(Money::toCents($this->data['expenditure'])) : 'R 0.00' }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-neutral-500">Rate</span>
                        <span class="font-medium text-neutral-900">{{ $this->selectedCategory?->reimbursement_percentage ?? 0 }}%</span>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-neutral-200 pt-3">
                        <span class="font-medium text-neutral-700">Expected reimbursement</span>
                        <span class="text-lg font-semibold tracking-tight text-neutral-900">{{ Money::format($this->expectedReimbursement) }}</span>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Claim requirements</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    @if (! $this->selectedCategory)
                        <p class="text-neutral-500">Select an activity category to see the documents and deadline that apply.</p>
                    @else
                        <div class="flex items-start gap-2.5">
                            <x-ui.icon name="clock" class="mt-0.5 size-4 shrink-0 text-neutral-400" />
                            <p class="text-neutral-600">Submit within <span class="font-medium text-neutral-900">{{ $this->selectedCategory->submission_window_days }} days</span> of the activity date.</p>
                        </div>
                        <div class="flex items-start gap-2.5">
                            <x-ui.icon name="percent" class="mt-0.5 size-4 shrink-0 text-neutral-400" />
                            <p class="text-neutral-600">VWSA reimburses <span class="font-medium text-neutral-900">{{ $this->selectedCategory->reimbursement_percentage }}%</span> of approved expenditure.</p>
                        </div>
                        <div class="border-t border-neutral-100 pt-3">
                            <p class="text-xs font-medium text-neutral-700">Required documents</p>
                            <ul class="mt-2 space-y-1.5">
                                @forelse ($this->selectedCategory->requiredDocumentLabels() as $label)
                                    <li class="flex items-center gap-2 text-neutral-600">
                                        <x-ui.icon name="check" class="size-3.5 text-neutral-400" />
                                        {{ $label }}
                                    </li>
                                @empty
                                    <li class="text-neutral-500">No documents required for this category.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </div>
            </section>

            <div class="rounded-xl border border-neutral-200 bg-neutral-50 p-4 text-xs leading-5 text-neutral-500">
                <div class="flex items-start gap-2">
                    <x-ui.icon name="shield-check" class="mt-0.5 size-4 shrink-0 text-neutral-400" />
                    <p>Claims are validated before submission. Duplicate claims for the same supplier, amount and activity date are blocked.</p>
                </div>
            </div>

            <div class="flex flex-col gap-2">
                <button type="submit" class="btn-primary h-10" wire:loading.attr="disabled" wire:target="submit">
                    <x-ui.icon name="send" class="size-4" />
                    Submit claim for review
                </button>
                <a href="{{ route('portal.claims.index') }}" wire:navigate class="btn-secondary h-10">Cancel</a>
            </div>
        </div>
    </form>
</div>
