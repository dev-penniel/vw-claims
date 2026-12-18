<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\Claim;
use App\Models\ClaimActivity;
use App\Models\ClaimComment;
use App\Models\ClaimDocument;
use App\Models\Dealership;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ClaimCommentAddedNotification;
use App\Notifications\ClaimStatusChangedNotification;
use App\Notifications\ClaimSubmittedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClaimService
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array{type: string, file: UploadedFile}>  $documents
     */
    public function submit(Dealership $dealership, User $user, array $data, array $documents = []): Claim
    {
        $category = ActivityCategory::query()
            ->whereKey($data['activity_category_id'])
            ->where('is_active', true)
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'data.activity_category_id' => 'Select an active marketing activity category.',
            ]);
        }

        $expenditure = (int) $data['expenditure_cents'];
        $eventDate = Carbon::parse($data['event_date']);

        if ($expenditure <= 0) {
            throw ValidationException::withMessages([
                'data.expenditure_cents' => 'Expenditure must be greater than zero.',
            ]);
        }

        $maxClaim = Setting::int('max_claim_cents', 15_000_000);

        if ($expenditure > $maxClaim) {
            throw ValidationException::withMessages([
                'data.expenditure_cents' => 'Expenditure exceeds the maximum claim value of '.number_format($maxClaim / 100, 2).' ZAR.',
            ]);
        }

        if ($eventDate->isFuture()) {
            throw ValidationException::withMessages([
                'data.event_date' => 'The activity date cannot be in the future.',
            ]);
        }

        if ($eventDate->copy()->startOfDay()->lt(today()->subDays($category->submission_window_days))) {
            throw ValidationException::withMessages([
                'data.event_date' => 'Claims for this activity must be submitted within '.$category->submission_window_days.' days of the activity date.',
            ]);
        }

        $this->guardAgainstDuplicate($dealership, $data, $eventDate);

        $providedTypes = collect($documents)->pluck('type')->all();

        foreach ($category->requiredDocumentTypes() as $requiredType) {
            if (! in_array($requiredType, $providedTypes, true)) {
                throw ValidationException::withMessages([
                    'documents' => 'A '.strtolower(ClaimDocument::typeLabels()[$requiredType]).' is required for '.$category->name.'.',
                ]);
            }
        }

        $percentage = $category->reimbursement_percentage;

        $claim = DB::transaction(function () use ($dealership, $user, $data, $documents, $category, $percentage, $expenditure, $eventDate) {
            $claim = Claim::query()->create([
                'reference' => $this->nextReference($eventDate->year),
                'dealership_id' => $dealership->id,
                'user_id' => $user->id,
                'activity_category_id' => $category->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'event_date' => $eventDate,
                'supplier_name' => $data['supplier_name'],
                'supplier_contact' => $data['supplier_contact'] ?? null,
                'expenditure_cents' => $expenditure,
                'reimbursement_percentage' => $percentage,
                'expected_reimbursement_cents' => (int) round($expenditure * $percentage / 100),
                'status' => ClaimStatus::Submitted,
                'submitted_at' => now(),
            ]);

            foreach ($documents as $document) {
                $this->storeDocument($claim, $user, $document['file'], $document['type'], recordActivity: false);
            }

            ClaimActivity::record(
                $claim,
                $user,
                'claim_submitted',
                'Claim submitted for VWSA review with '.count($documents).' supporting document(s).',
                null,
                ClaimStatus::Submitted->value,
            );

            return $claim;
        });

        $this->notifyAdmins($claim);

        return $claim->fresh();
    }

    public function startReview(Claim $claim, User $admin): Claim
    {
        $this->assertAdmin($admin);

        if ($claim->status !== ClaimStatus::Submitted) {
            throw ValidationException::withMessages(['review' => 'Only submitted claims can be moved into review.']);
        }

        $claim = $this->transition($claim, $admin, ClaimStatus::UnderReview, 'Review started by VWSA.');

        $this->notifyDealership($claim, ClaimStatus::UnderReview);

        return $claim;
    }

    public function approve(Claim $claim, User $admin, int $approvedAmountCents, ?string $notes = null): Claim
    {
        $this->assertAdmin($admin);
        $this->assertReviewable($claim);

        $approvedAmountCents = max(1, $approvedAmountCents);

        if ($approvedAmountCents > $claim->expected_reimbursement_cents) {
            throw ValidationException::withMessages([
                'review.approved_amount' => 'The approved amount cannot exceed the expected reimbursement of R '.number_format($claim->expected_reimbursement_cents / 100, 2).'.',
            ]);
        }

        DB::transaction(function () use ($claim, $admin, $approvedAmountCents, $notes) {
            $from = $claim->status;

            $claim->update([
                'status' => ClaimStatus::Approved,
                'approved_amount_cents' => $approvedAmountCents,
                'decision_notes' => $notes,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            ClaimActivity::record(
                $claim,
                $admin,
                'claim_approved',
                'Claim approved for reimbursement of R '.number_format($approvedAmountCents / 100, 2).'.',
                $from->value,
                ClaimStatus::Approved->value,
                ['approved_amount_cents' => $approvedAmountCents],
            );
        });

        $this->notifyDealership($claim->fresh(), ClaimStatus::Approved, $notes);

        return $claim->fresh();
    }

    public function reject(Claim $claim, User $admin, string $reason): Claim
    {
        $this->assertAdmin($admin);
        $this->assertReviewable($claim);

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['review.reason' => 'Provide a reason for rejecting this claim.']);
        }

        DB::transaction(function () use ($claim, $admin, $reason) {
            $from = $claim->status;

            $claim->update([
                'status' => ClaimStatus::Rejected,
                'approved_amount_cents' => null,
                'decision_notes' => $reason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            ClaimActivity::record(
                $claim,
                $admin,
                'claim_rejected',
                'Claim rejected: '.$reason,
                $from->value,
                ClaimStatus::Rejected->value,
            );
        });

        $this->notifyDealership($claim->fresh(), ClaimStatus::Rejected, $reason);

        return $claim->fresh();
    }

    public function requestInformation(Claim $claim, User $admin, string $message): Claim
    {
        $this->assertAdmin($admin);
        $this->assertReviewable($claim);

        if (trim($message) === '') {
            throw ValidationException::withMessages(['review.message' => 'Explain what additional information is required.']);
        }

        DB::transaction(function () use ($claim, $admin, $message) {
            $from = $claim->status;

            $claim->update([
                'status' => ClaimStatus::InfoRequested,
                'decision_notes' => $message,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $claim->comments()->create([
                'user_id' => $admin->id,
                'body' => $message,
            ]);

            ClaimActivity::record(
                $claim,
                $admin,
                'info_requested',
                'Additional information requested from the dealership.',
                $from->value,
                ClaimStatus::InfoRequested->value,
            );
        });

        $this->notifyDealership($claim->fresh(), ClaimStatus::InfoRequested, $message);

        return $claim->fresh();
    }

    /**
     * @param  array<int, array{type: string, file: UploadedFile}>  $documents
     */
    public function resubmit(Claim $claim, User $user, ?string $comment = null, array $documents = []): Claim
    {
        if (! $claim->belongsToDealership((int) $user->dealership_id)) {
            throw ValidationException::withMessages(['claim' => 'You can only update claims for your own dealership.']);
        }

        if (! $claim->canBeResubmitted()) {
            throw ValidationException::withMessages(['claim' => 'This claim is not awaiting additional information.']);
        }

        DB::transaction(function () use ($claim, $user, $comment, $documents) {
            foreach ($documents as $document) {
                $this->storeDocument($claim, $user, $document['file'], $document['type']);
            }

            $claim->refresh();
            $this->assertRequiredDocumentsPresent($claim);

            if (filled($comment)) {
                $claim->comments()->create([
                    'user_id' => $user->id,
                    'body' => $comment,
                ]);
            }

            $from = $claim->status;

            $claim->update([
                'status' => ClaimStatus::Submitted,
                'decision_notes' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'submitted_at' => now(),
            ]);

            ClaimActivity::record(
                $claim,
                $user,
                'claim_resubmitted',
                'Additional information supplied and claim resubmitted for review.',
                $from->value,
                ClaimStatus::Submitted->value,
            );
        });

        $this->notifyAdmins($claim->fresh(), resubmitted: true);

        return $claim->fresh();
    }

    public function markPaid(Claim $claim, User $admin, ?string $paymentReference = null): Claim
    {
        $this->assertAdmin($admin);

        if ($claim->status !== ClaimStatus::Approved) {
            throw ValidationException::withMessages(['payment' => 'Only approved claims can be marked as reimbursed.']);
        }

        DB::transaction(function () use ($claim, $admin, $paymentReference) {
            $claim->update([
                'status' => ClaimStatus::Paid,
                'paid_at' => now(),
            ]);

            ClaimActivity::record(
                $claim,
                $admin,
                'reimbursement_paid',
                'Reimbursement paid'.(filled($paymentReference) ? ' (payment reference: '.$paymentReference.')' : '').'.',
                ClaimStatus::Approved->value,
                ClaimStatus::Paid->value,
                ['payment_reference' => $paymentReference],
            );
        });

        $this->notifyDealership($claim->fresh(), ClaimStatus::Paid);

        return $claim->fresh();
    }

    public function addComment(Claim $claim, User $user, string $body): ClaimComment
    {
        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['commentBody' => 'Enter a comment before sending.']);
        }

        if (mb_strlen($body) > 2000) {
            throw ValidationException::withMessages(['commentBody' => 'Comments may not be longer than 2,000 characters.']);
        }

        $comment = DB::transaction(function () use ($claim, $user, $body) {
            $comment = $claim->comments()->create([
                'user_id' => $user->id,
                'body' => $body,
            ]);

            ClaimActivity::record(
                $claim,
                $user,
                'comment_added',
                'Comment added to the claim discussion.',
            );

            return $comment;
        });

        $recipients = $user->isAdmin()
            ? $claim->dealership->users()->get()
            : User::query()->where('role', User::ROLE_ADMIN)->get()
                ->merge($claim->dealership->users()->whereKeyNot($user->id)->get());

        Notification::send($recipients->unique('id'), new ClaimCommentAddedNotification($claim, $comment));

        return $comment;
    }

    public function addDocument(Claim $claim, User $user, UploadedFile $file, string $type): ClaimDocument
    {
        if (! array_key_exists($type, ClaimDocument::typeLabels())) {
            throw ValidationException::withMessages(['documents' => 'Select a valid document type.']);
        }

        return DB::transaction(fn () => $this->storeDocument($claim, $user, $file, $type));
    }

    /**
     * @return Collection<int, string>
     */
    public function missingRequiredDocuments(Claim $claim): Collection
    {
        $claim->loadMissing(['documents', 'category']);

        return collect($claim->category->requiredDocumentTypes())
            ->reject(fn (string $type) => $claim->documents->contains('type', $type))
            ->map(fn (string $type) => ClaimDocument::typeLabels()[$type])
            ->values();
    }

    private function storeDocument(Claim $claim, User $user, UploadedFile $file, string $type, bool $recordActivity = true): ClaimDocument
    {
        if ($file->getSize() > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['documents' => 'Each document must be smaller than 10 MB.']);
        }

        if (! in_array($file->getClientOriginalExtension(), ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            throw ValidationException::withMessages(['documents' => 'Documents must be PDF, JPG or PNG files.']);
        }

        $directory = 'claims/'.$claim->dealership_id.'/'.$claim->id;
        $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs($directory, $filename, 'public');

        $document = $claim->documents()->create([
            'uploaded_by' => $user->id,
            'type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);

        if ($recordActivity) {
            ClaimActivity::record(
                $claim,
                $user,
                'document_uploaded',
                $document->typeLabel().' uploaded: '.$document->original_name,
            );
        }

        return $document;
    }

    private function transition(Claim $claim, User $admin, ClaimStatus $to, string $description): Claim
    {
        $from = $claim->status;

        $claim->update(['status' => $to]);

        ClaimActivity::record($claim, $admin, 'status_changed', $description, $from->value, $to->value);

        return $claim->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardAgainstDuplicate(Dealership $dealership, array $data, Carbon $eventDate): void
    {
        $duplicate = $dealership->claims()
            ->whereRaw('LOWER(supplier_name) = ?', [Str::lower(trim((string) $data['supplier_name']))])
            ->where('expenditure_cents', (int) $data['expenditure_cents'])
            ->whereDate('event_date', $eventDate->toDateString())
            ->where('status', '!=', ClaimStatus::Rejected->value)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'data.supplier_name' => 'A claim for this supplier, amount and activity date already exists. Duplicate submissions are not allowed.',
            ]);
        }
    }

    private function assertRequiredDocumentsPresent(Claim $claim): void
    {
        $missing = $this->missingRequiredDocuments($claim);

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                'documents' => 'Still required: '.$missing->implode(', ').'.',
            ]);
        }
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->isAdmin()) {
            throw ValidationException::withMessages(['review' => 'Only VWSA administrators can review claims.']);
        }
    }

    private function assertReviewable(Claim $claim): void
    {
        if (! $claim->status->canBeReviewed()) {
            throw ValidationException::withMessages(['review' => 'This claim is no longer in the review queue.']);
        }
    }

    private function notifyAdmins(Claim $claim, bool $resubmitted = false): void
    {
        $admins = User::query()->where('role', User::ROLE_ADMIN)->get();

        Notification::send($admins, new ClaimSubmittedNotification($claim));
    }

    private function notifyDealership(Claim $claim, ClaimStatus $status, ?string $note = null): void
    {
        $recipients = $claim->dealership->users()->get();

        Notification::send($recipients, new ClaimStatusChangedNotification($claim, $status, $note));
    }

    private function nextReference(int $year): string
    {
        $sequence = (int) Claim::query()->whereYear('created_at', $year)->max('id') + 1;

        do {
            $reference = sprintf('VWSA-%d-%04d', $year, $sequence++);
        } while (Claim::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
