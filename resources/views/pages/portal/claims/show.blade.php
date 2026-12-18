<?php

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Setting;
use App\Services\ClaimService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Claim detail')] class extends Component {
    use WithFileUploads;

    public Claim $claim;

    public string $commentBody = '';

    public $newDocument;

    public string $newDocumentType = ClaimDocument::TYPE_INVOICE;

    public function mount(Claim $claim): void
    {
        Gate::authorize('view', $claim);

        $this->claim = $claim->load([
            'dealership',
            'category',
            'submitter',
            'reviewer',
            'documents.uploader',
            'comments.user',
            'activities.user',
        ]);
    }

    #[Computed]
    public function missingDocuments()
    {
        return app(ClaimService::class)->missingRequiredDocuments($this->claim);
    }

    public function addComment(ClaimService $claims): void
    {
        Gate::authorize('comment', $this->claim);

        try {
            $claims->addComment($this->claim, auth()->user(), $this->commentBody);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return;
        }

        $this->commentBody = '';
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Comment added to the claim discussion.');
    }

    public function addDocument(ClaimService $claims): void
    {
        Gate::authorize('comment', $this->claim);

        $this->validate([
            'newDocument' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'newDocumentType' => ['required', 'in:'.implode(',', array_keys(ClaimDocument::typeLabels()))],
        ], [
            'newDocument.required' => 'Choose a document to upload.',
        ]);

        try {
            $claims->addDocument($this->claim, auth()->user(), $this->newDocument, $this->newDocumentType);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return;
        }

        $this->newDocument = null;
        $this->refreshClaim();
        unset($this->missingDocuments);
        Flux::toast(variant: 'success', text: 'Supporting document uploaded.');
    }

    public function resubmit(ClaimService $claims): void
    {
        Gate::authorize('resubmit', $this->claim);

        try {
            $claims->resubmit($this->claim, auth()->user(), $this->commentBody ?: null);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            return;
        }

        $this->commentBody = '';
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Claim resubmitted. VWSA has been notified.');
    }

    private function refreshClaim(): void
    {
        $this->claim = $this->claim->fresh([
            'dealership',
            'category',
            'submitter',
            'reviewer',
            'documents.uploader',
            'comments.user',
            'activities.user',
        ]);
    }
}; ?>

<div class="mx-auto max-w-7xl">
    <x-ui.page-header
        :title="$claim->reference"
        :description="$claim->title"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('portal.dashboard')], ['label' => 'My claims', 'url' => route('portal.claims.index')], ['label' => $claim->reference]]"
    >
        <x-slot:actions>
            <a href="{{ route('claims.record', $claim) }}" class="btn-secondary">
                <x-ui.icon name="download" class="size-4" />
                Download record
            </a>
            <a href="{{ route('portal.claims.index') }}" wire:navigate class="btn-secondary">
                <x-ui.icon name="arrow-left" class="size-4" />
                All claims
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($claim->status === ClaimStatus::InfoRequested)
        <div class="mb-5">
            <x-ui.alert tone="warning" icon="alert-circle">
                <p class="font-medium">VWSA needs more information</p>
                <p class="mt-1 leading-6">{{ $claim->decision_notes }}</p>
                @if ($this->missingDocuments->isNotEmpty())
                    <p class="mt-2 text-xs font-medium">Still required: {{ $this->missingDocuments->implode(', ') }}</p>
                @endif
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Rejected)
        <div class="mb-5">
            <x-ui.alert tone="danger" icon="x-circle">
                <p class="font-medium">This claim was not approved</p>
                <p class="mt-1 leading-6">{{ $claim->decision_notes }}</p>
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Approved)
        <div class="mb-5">
            <x-ui.alert tone="success" icon="check-circle">
                <p class="font-medium">Approved for reimbursement of {{ Money::format($claim->approved_amount_cents) }}</p>
                <p class="mt-1 leading-6">The reimbursement is included in VWSA's outstanding payment summary.</p>
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Paid)
        <div class="mb-5">
            <x-ui.alert tone="success" icon="banknote">
                <p class="font-medium">Reimbursement paid on {{ $claim->paid_at?->format('d F Y') }}</p>
                <p class="mt-1 leading-6">{{ Money::format($claim->approved_amount_cents) }} was reimbursed to your dealership.</p>
            </x-ui.alert>
        </div>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_21rem]">
        <div class="space-y-5">
            @include('partials.claims.summary', ['claim' => $claim])

            @if ($claim->status === ClaimStatus::InfoRequested)
                <section class="card border-amber-200">
                    <div class="card-header bg-amber-50/50">
                        <div class="flex items-center gap-3">
                            <span class="flex size-8 items-center justify-center rounded-lg bg-amber-100 text-amber-700">
                                <x-ui.icon name="upload" class="size-4" />
                            </span>
                            <div>
                                <h2 class="section-title">Respond to the information request</h2>
                                <p class="section-subtitle">Upload the required documents, then resubmit the claim for review.</p>
                            </div>
                        </div>
                    </div>

                    <div class="card-body space-y-4">
                        <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            <div>
                                <label class="label">Document type</label>
                                <select wire:model="newDocumentType" class="select">
                                    @foreach (ClaimDocument::typeLabels() as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="label">Choose file</label>
                                <input type="file" wire:model="newDocument" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-xs text-neutral-500 file:mr-3 file:rounded-md file:border-0 file:bg-neutral-900 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-white">
                                @error('newDocument') <p class="error">{{ $message }}</p> @enderror
                            </div>
                            <button type="button" wire:click="addDocument" class="btn-secondary" wire:loading.attr="disabled" wire:target="addDocument,newDocument">
                                <x-ui.icon name="upload" class="size-4" />
                                Upload
                            </button>
                        </div>

                        @if ($this->missingDocuments->isNotEmpty())
                            <x-ui.alert tone="warning" icon="paperclip">
                                Required before resubmission: <span class="font-medium">{{ $this->missingDocuments->implode(', ') }}</span>
                            </x-ui.alert>
                        @else
                            <x-ui.alert tone="success" icon="check-circle">All required documents are present. You can resubmit for review.</x-ui.alert>
                        @endif

                        <div>
                            <label class="label">Response to VWSA (optional)</label>
                            <textarea wire:model="commentBody" rows="3" class="textarea" placeholder="Add context for the reviewer..."></textarea>
                            @error('commentBody') <p class="error">{{ $message }}</p> @enderror
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-xs text-neutral-500">Resubmitting moves the claim back into the VWSA review queue.</p>
                            <button type="button" wire:click="resubmit" class="btn-primary" wire:loading.attr="disabled" wire:target="resubmit">
                                <x-ui.icon name="send" class="size-4" />
                                Resubmit claim
                            </button>
                        </div>
                    </div>
                </section>
            @endif

            @include('partials.claims.documents', ['claim' => $claim])

            @include('partials.claims.comments', ['claim' => $claim, 'showForm' => true])

            @include('partials.claims.timeline', ['claim' => $claim])
        </div>

        <div class="space-y-5">
            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Claim financials</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-neutral-500">Expenditure</span>
                        <span class="font-semibold text-neutral-900">{{ Money::format($claim->expenditure_cents) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-neutral-500">Reimbursement rate</span>
                        <span class="font-medium text-neutral-900">{{ $claim->reimbursement_percentage }}%</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-neutral-500">Expected</span>
                        <span class="font-medium text-neutral-900">{{ Money::format($claim->expected_reimbursement_cents) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-neutral-100 pt-3">
                        <span class="font-medium text-neutral-700">Approved</span>
                        <span class="font-semibold {{ $claim->approved_amount_cents ? 'text-emerald-700' : 'text-neutral-400' }}">
                            {{ $claim->approved_amount_cents ? Money::format($claim->approved_amount_cents) : 'Pending' }}
                        </span>
                    </div>
                    @if ($claim->paid_at)
                        <div class="flex items-center justify-between">
                            <span class="text-neutral-500">Paid</span>
                            <span class="font-medium text-emerald-700">{{ $claim->paid_at->format('d M Y') }}</span>
                        </div>
                    @endif
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Claim progress</h2>
                </div>
                <div class="card-body">
                    @php
                        $steps = [
                            ['label' => 'Submitted', 'done' => true, 'current' => $claim->status === ClaimStatus::Submitted],
                            ['label' => 'VWSA review', 'done' => in_array($claim->status, [ClaimStatus::UnderReview, ClaimStatus::InfoRequested, ClaimStatus::Approved, ClaimStatus::Rejected, ClaimStatus::Paid], true), 'current' => $claim->status === ClaimStatus::UnderReview || $claim->status === ClaimStatus::InfoRequested],
                            ['label' => 'Decision', 'done' => in_array($claim->status, [ClaimStatus::Approved, ClaimStatus::Rejected, ClaimStatus::Paid], true), 'current' => $claim->status === ClaimStatus::Approved || $claim->status === ClaimStatus::Rejected],
                            ['label' => 'Reimbursement', 'done' => $claim->status === ClaimStatus::Paid, 'current' => $claim->status === ClaimStatus::Paid],
                        ];
                    @endphp

                    <ol class="space-y-4">
                        @foreach ($steps as $step)
                            <li class="flex items-start gap-3">
                                <span class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full border {{ $step['done'] ? 'border-neutral-900 bg-neutral-900 text-white' : 'border-neutral-200 bg-white text-neutral-300' }}">
                                    @if ($step['done'])
                                        <x-ui.icon name="check" class="size-3.5" />
                                    @else
                                        <span class="size-1.5 rounded-full bg-neutral-300"></span>
                                    @endif
                                </span>
                                <div>
                                    <p class="text-sm {{ $step['current'] ? 'font-semibold text-neutral-900' : ($step['done'] ? 'font-medium text-neutral-700' : 'text-neutral-400') }}">{{ $step['label'] }}</p>
                                    @if ($step['current'] && $claim->status === ClaimStatus::InfoRequested)
                                        <p class="text-xs text-amber-700">Waiting on your response</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Need help?</h2>
                </div>
                <div class="card-body space-y-3 text-sm text-neutral-600">
                    <p>Contact the VWSA marketing fund team if you need clarity on requirements or a decision.</p>
                    <a href="mailto:marketingfund@vwsa.co.za" class="flex items-center gap-2 font-medium text-neutral-900 hover:underline">
                        <x-ui.icon name="mail" class="size-4 text-neutral-400" />
                        marketingfund@vwsa.co.za
                    </a>
                    <p class="text-xs text-neutral-400">Programme year {{ Setting::financialYear() }}</p>
                </div>
            </section>
        </div>
    </div>
</div>
