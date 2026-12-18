<?php

use App\Enums\ClaimStatus;
use App\Models\Claim;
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

new #[Title('Review claim')] class extends Component {
    use WithFileUploads;

    public Claim $claim;

    public string $commentBody = '';

    public string $reviewNotes = '';

    public string $approvedAmount = '';

    public string $rejectionReason = '';

    public string $infoMessage = '';

    public string $paymentReference = '';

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

    public function startReview(ClaimService $claims): void
    {
        Gate::authorize('review', $this->claim);

        try {
            $claims->startReview($this->claim, auth()->user());
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Claim moved into review.');
    }

    public function openApprove(): void
    {
        Gate::authorize('review', $this->claim);

        $this->approvedAmount = (string) Money::toRand($this->claim->expected_reimbursement_cents);
        $this->reviewNotes = '';
        $this->resetValidation();
        Flux::modal('review-approve')->show();
    }

    public function approve(ClaimService $claims): void
    {
        Gate::authorize('review', $this->claim);

        $this->validate([
            'approvedAmount' => ['required', 'numeric', 'min:0.01', 'max:'.Money::toRand($this->claim->expected_reimbursement_cents)],
            'reviewNotes' => ['nullable', 'string', 'max:1000'],
        ], [
            'approvedAmount.max' => 'The approved amount cannot exceed the expected reimbursement.',
        ]);

        try {
            $claims->approve($this->claim, auth()->user(), Money::toCents($this->approvedAmount), $this->reviewNotes ?: null);
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        Flux::modal('review-approve')->close();
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Claim approved for reimbursement.');
    }

    public function openReject(): void
    {
        Gate::authorize('review', $this->claim);

        $this->rejectionReason = '';
        $this->resetValidation();
        Flux::modal('review-reject')->show();
    }

    public function reject(ClaimService $claims): void
    {
        Gate::authorize('review', $this->claim);

        $this->validate([
            'rejectionReason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $claims->reject($this->claim, auth()->user(), $this->rejectionReason);
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        Flux::modal('review-reject')->close();
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Claim rejected and the dealership notified.');
    }

    public function openRequestInfo(): void
    {
        Gate::authorize('review', $this->claim);

        $this->infoMessage = '';
        $this->resetValidation();
        Flux::modal('review-info')->show();
    }

    public function requestInfo(ClaimService $claims): void
    {
        Gate::authorize('review', $this->claim);

        $this->validate([
            'infoMessage' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $claims->requestInformation($this->claim, auth()->user(), $this->infoMessage);
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        Flux::modal('review-info')->close();
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Information request sent to the dealership.');
    }

    public function openPayment(): void
    {
        Gate::authorize('markPaid', $this->claim);

        $this->paymentReference = '';
        $this->resetValidation();
        Flux::modal('review-payment')->show();
    }

    public function markPaid(ClaimService $claims): void
    {
        Gate::authorize('markPaid', $this->claim);

        $this->validate([
            'paymentReference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $claims->markPaid($this->claim, auth()->user(), $this->paymentReference ?: null);
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        Flux::modal('review-payment')->close();
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Claim marked as reimbursed.');
    }

    public function addComment(ClaimService $claims): void
    {
        Gate::authorize('comment', $this->claim);

        try {
            $claims->addComment($this->claim, auth()->user(), $this->commentBody);
        } catch (ValidationException $exception) {
            $this->handleValidation($exception);

            return;
        }

        $this->commentBody = '';
        $this->refreshClaim();
        Flux::toast(variant: 'success', text: 'Comment added to the claim discussion.');
    }

    public function closeModal(string $name): void
    {
        Flux::modal($name)->close();
    }

    private function handleValidation(ValidationException $exception): void
    {
        foreach ($exception->errors() as $key => $messages) {
            $this->addError($key, $messages[0]);
        }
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

        unset($this->missingDocuments);
    }
}; ?>

<div>
    <x-ui.page-header
        :title="$claim->reference"
        :description="$claim->title"
        :breadcrumbs="[['label' => 'Dashboard', 'url' => route('admin.dashboard')], ['label' => 'Claims', 'url' => route('admin.claims.index')], ['label' => $claim->reference]]"
    >
        <x-slot:actions>
            <a href="{{ route('claims.record', $claim) }}" class="btn-secondary">
                <x-ui.icon name="download" class="size-4" />
                Record
            </a>
            <a href="{{ route('admin.claims.index') }}" wire:navigate class="btn-secondary">
                <x-ui.icon name="arrow-left" class="size-4" />
                All claims
            </a>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($claim->status === ClaimStatus::InfoRequested)
        <div class="mb-5">
            <x-ui.alert tone="warning" icon="alert-circle">
                <p class="font-medium">Waiting on the dealership</p>
                <p class="mt-1 leading-6">{{ $claim->decision_notes }}</p>
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Rejected)
        <div class="mb-5">
            <x-ui.alert tone="danger" icon="x-circle">
                <p class="font-medium">Claim rejected</p>
                <p class="mt-1 leading-6">{{ $claim->decision_notes }}</p>
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Approved)
        <div class="mb-5">
            <x-ui.alert tone="success" icon="check-circle">
                <p class="font-medium">Approved for {{ Money::format($claim->approved_amount_cents) }}</p>
                <p class="mt-1 leading-6">This reimbursement is outstanding until the payment run is completed.</p>
            </x-ui.alert>
        </div>
    @elseif ($claim->status === ClaimStatus::Paid)
        <div class="mb-5">
            <x-ui.alert tone="success" icon="banknote">
                <p class="font-medium">Reimbursement paid on {{ $claim->paid_at?->format('d F Y') }}</p>
                <p class="mt-1 leading-6">The claim is closed and fully auditable.</p>
            </x-ui.alert>
        </div>
    @endif

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-5">
            @include('partials.claims.summary', ['claim' => $claim, 'showDealership' => true])

            @if ($claim->status->canBeReviewed())
                <section class="card">
                    <div class="card-header">
                        <div class="flex items-center gap-3">
                            <span class="flex size-8 items-center justify-center rounded-lg bg-neutral-100 text-neutral-600">
                                <x-ui.icon name="clipboard-check" class="size-4" />
                            </span>
                            <div>
                                <h2 class="section-title">VWSA review decision</h2>
                                <p class="section-subtitle">Approve, reject or request additional documents from the dealership.</p>
                            </div>
                        </div>
                    </div>

                    <div class="card-body space-y-4">
                        @if ($this->missingDocuments->isNotEmpty())
                            <x-ui.alert tone="warning" icon="paperclip">
                                Required documents are missing: <span class="font-medium">{{ $this->missingDocuments->implode(', ') }}</span>. You can still request information from the dealership.
                            </x-ui.alert>
                        @endif

                        <div class="flex flex-wrap gap-2">
                            @if ($claim->status === ClaimStatus::Submitted)
                                <button type="button" wire:click="startReview" class="btn-secondary">
                                    <x-ui.icon name="eye" class="size-4" />
                                    Start review
                                </button>
                            @endif

                            <button type="button" wire:click="openApprove" class="btn-success">
                                <x-ui.icon name="check-circle" class="size-4" />
                                Approve
                            </button>
                            <button type="button" wire:click="openRequestInfo" class="btn-secondary">
                                <x-ui.icon name="alert-circle" class="size-4" />
                                Request information
                            </button>
                            <button type="button" wire:click="openReject" class="btn-danger">
                                <x-ui.icon name="x-circle" class="size-4" />
                                Reject
                            </button>
                        </div>

                        <p class="text-xs text-neutral-500">Decisions are recorded in the audit trail and the dealership is notified automatically.</p>
                    </div>
                </section>
            @elseif ($claim->status === ClaimStatus::Approved)
                <section class="card">
                    <div class="card-header">
                        <div>
                            <h2 class="section-title">Reimbursement</h2>
                            <p class="section-subtitle">Record the payment once the reimbursement has been made.</p>
                        </div>
                    </div>
                    <div class="card-body flex flex-wrap items-center justify-between gap-3">
                        <div class="text-sm">
                            <p class="text-neutral-500">Approved amount</p>
                            <p class="text-lg font-semibold text-neutral-900">{{ Money::format($claim->approved_amount_cents) }}</p>
                        </div>
                        <button type="button" wire:click="openPayment" class="btn-primary">
                            <x-ui.icon name="banknote" class="size-4" />
                            Mark as reimbursed
                        </button>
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
                        <span class="text-neutral-500">Configured rate</span>
                        <span class="font-medium text-neutral-900">{{ $claim->reimbursement_percentage }}%</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-neutral-500">Expected reimbursement</span>
                        <span class="font-medium text-neutral-900">{{ Money::format($claim->expected_reimbursement_cents) }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-neutral-100 pt-3">
                        <span class="font-medium text-neutral-700">Approved</span>
                        <span class="font-semibold {{ $claim->approved_amount_cents ? 'text-emerald-700' : 'text-neutral-400' }}">
                            {{ $claim->approved_amount_cents ? Money::format($claim->approved_amount_cents) : 'Pending' }}
                        </span>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Dealership</h2>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <div>
                        <a href="{{ route('admin.dealerships.show', $claim->dealership) }}" wire:navigate class="font-medium text-neutral-900 hover:underline">{{ $claim->dealership->name }}</a>
                        <p class="text-xs text-neutral-500">{{ $claim->dealership->code }} · {{ $claim->dealership->city }}</p>
                    </div>
                    <div class="border-t border-neutral-100 pt-3">
                        <div class="flex justify-between py-0.5"><span class="text-neutral-500">{{ Setting::financialYear() }} allocation</span><span class="font-medium">{{ Money::format($claim->dealership->allocatedCents(Setting::financialYear())) }}</span></div>
                        <div class="flex justify-between py-0.5"><span class="text-neutral-500">Approved spend</span><span class="font-medium">{{ Money::format($claim->dealership->approvedExpenditureCents(Setting::financialYear())) }}</span></div>
                        <div class="flex justify-between py-0.5"><span class="text-neutral-500">Remaining</span><span class="font-medium">{{ Money::format($claim->dealership->remainingCents(Setting::financialYear())) }}</span></div>
                    </div>
                    <div class="border-t border-neutral-100 pt-3 text-xs text-neutral-500">
                        <p>{{ $claim->dealership->contact_name }}</p>
                        <p>{{ $claim->dealership->contact_email }}</p>
                        <p>{{ $claim->dealership->contact_phone }}</p>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="section-title">Claim metadata</h2>
                </div>
                <div class="card-body space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><span class="text-neutral-500">Reference</span><span class="font-medium text-neutral-900">{{ $claim->reference }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-neutral-500">Category</span><span class="text-right font-medium text-neutral-900">{{ $claim->category->name }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-neutral-500">Activity date</span><span class="font-medium text-neutral-900">{{ $claim->event_date->format('d M Y') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-neutral-500">Submitted</span><span class="font-medium text-neutral-900">{{ $claim->submitted_at?->format('d M Y') }}</span></div>
                    <div class="flex justify-between gap-3"><span class="text-neutral-500">Documents</span><span class="font-medium text-neutral-900">{{ $claim->documents->count() }}</span></div>
                </div>
            </section>
        </div>
    </div>

    <flux:modal name="review-approve" class="md:w-[30rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Approve claim</h2>
                <p class="mt-1 text-sm text-neutral-500">{{ $claim->reference }} · {{ $claim->dealership->name }}</p>
            </div>

            <div class="rounded-lg border border-neutral-200 bg-neutral-50 p-3 text-sm">
                <div class="flex justify-between py-0.5"><span class="text-neutral-500">Expenditure</span><span class="font-medium">{{ Money::format($claim->expenditure_cents) }}</span></div>
                <div class="flex justify-between py-0.5"><span class="text-neutral-500">Expected at {{ $claim->reimbursement_percentage }}%</span><span class="font-medium">{{ Money::format($claim->expected_reimbursement_cents) }}</span></div>
            </div>

            <div>
                <label class="label">Approved reimbursement (ZAR) <span class="text-red-500">*</span></label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-neutral-500">R</span>
                    <input type="number" step="0.01" wire:model="approvedAmount" class="input pl-8">
                </div>
                @error('approvedAmount') <p class="error">{{ $message }}</p> @enderror
                @error('review.approved_amount') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label">Approval note (optional)</label>
                <textarea wire:model="reviewNotes" rows="3" class="textarea" placeholder="Notes for the dealership..."></textarea>
                @error('reviewNotes') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeModal('review-approve')" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="approve" class="btn-success">Approve claim</button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="review-reject" class="md:w-[30rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Reject claim</h2>
                <p class="mt-1 text-sm text-neutral-500">The dealership will be notified with your reason.</p>
            </div>

            <div>
                <label class="label">Reason for rejection <span class="text-red-500">*</span></label>
                <textarea wire:model="rejectionReason" rows="4" class="textarea" placeholder="Explain why the claim cannot be approved..."></textarea>
                @error('rejectionReason') <p class="error">{{ $message }}</p> @enderror
                @error('review.reason') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeModal('review-reject')" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="reject" class="btn-danger">Reject claim</button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="review-info" class="md:w-[30rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Request more information</h2>
                <p class="mt-1 text-sm text-neutral-500">Tell the dealership exactly what is needed.</p>
            </div>

            <div>
                <label class="label">Message to the dealership <span class="text-red-500">*</span></label>
                <textarea wire:model="infoMessage" rows="4" class="textarea" placeholder="e.g. Please upload a proof of payment showing the full supplier banking details."></textarea>
                @error('infoMessage') <p class="error">{{ $message }}</p> @enderror
                @error('review.message') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeModal('review-info')" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="requestInfo" class="btn-primary">Send request</button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="review-payment" class="md:w-[28rem]">
        <div class="space-y-5">
            <div>
                <h2 class="text-lg font-semibold tracking-tight text-neutral-900">Mark reimbursement paid</h2>
                <p class="mt-1 text-sm text-neutral-500">{{ Money::format($claim->approved_amount_cents) }} to {{ $claim->dealership->name }}</p>
            </div>

            <div>
                <label class="label">Payment reference (optional)</label>
                <input type="text" wire:model="paymentReference" class="input" placeholder="e.g. PAY-2026-00412">
                @error('paymentReference') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-neutral-200 pt-4">
                <button type="button" wire:click="closeModal('review-payment')" class="btn-secondary">Cancel</button>
                <button type="button" wire:click="markPaid" class="btn-primary">Confirm payment</button>
            </div>
        </div>
    </flux:modal>
</div>
