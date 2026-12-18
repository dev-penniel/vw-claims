<?php

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\ClaimActivity;
use App\Models\ClaimComment;
use App\Models\ClaimDocument;
use App\Models\Dealership;
use App\Models\User;
use App\Notifications\ClaimCommentAddedNotification;
use App\Notifications\ClaimStatusChangedNotification;
use App\Notifications\ClaimSubmittedNotification;
use App\Services\ClaimService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();

    $this->dealership = Dealership::factory()->create();
    $this->dealer = User::factory()->forDealership($this->dealership)->create();
    $this->admin = User::factory()->admin()->create();
    $this->category = ActivityCategory::factory()->create([
        'reimbursement_percentage' => 60,
        'submission_window_days' => 45,
        'requires_invoice' => true,
        'requires_proof_of_payment' => true,
        'requires_photos' => false,
        'requires_screenshot' => false,
    ]);
    $this->service = app(ClaimService::class);
});

function claimPayload(ActivityCategory $category, array $overrides = []): array
{
    return array_merge([
        'activity_category_id' => $category->id,
        'title' => 'Spring test drive campaign',
        'description' => 'A weekend activation at the dealership.',
        'event_date' => now()->subDays(5)->toDateString(),
        'supplier_name' => 'Corporate Events SA',
        'supplier_contact' => 'hello@example.com',
        'expenditure_cents' => 1_000_000,
    ], $overrides);
}

function claimDocuments(): array
{
    return [
        ['type' => ClaimDocument::TYPE_INVOICE, 'file' => UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf')],
        ['type' => ClaimDocument::TYPE_PROOF_OF_PAYMENT, 'file' => UploadedFile::fake()->create('payment.pdf', 80, 'application/pdf')],
    ];
}

it('submits a claim with documents and snapshots the reimbursement rule', function () {
    $claim = $this->service->submit(
        $this->dealership,
        $this->dealer,
        claimPayload($this->category),
        claimDocuments(),
    );

    expect($claim->status)->toBe(ClaimStatus::Submitted)
        ->and($claim->reimbursement_percentage)->toBe(60)
        ->and($claim->expected_reimbursement_cents)->toBe(600_000)
        ->and($claim->documents)->toHaveCount(2)
        ->and($claim->activities()->where('type', 'claim_submitted')->exists())->toBeTrue();

    Notification::assertSentTo($this->admin, ClaimSubmittedNotification::class);

    foreach ($claim->documents as $document) {
        Storage::disk('public')->assertExists($document->path);
    }
});

it('blocks submission when a required document is missing', function () {
    expect(fn () => $this->service->submit(
        $this->dealership,
        $this->dealer,
        claimPayload($this->category),
        [claimDocuments()[0]],
    ))->toThrow(ValidationException::class, 'proof of payment');

    expect(Claim::query()->count())->toBe(0);
});

it('prevents duplicate claims for the same supplier, amount and activity date', function () {
    $payload = claimPayload($this->category);

    $this->service->submit($this->dealership, $this->dealer, $payload, claimDocuments());

    expect(fn () => $this->service->submit($this->dealership, $this->dealer, $payload, claimDocuments()))
        ->toThrow(ValidationException::class, 'Duplicate submissions');

    expect(Claim::query()->count())->toBe(1);
});

it('rejects claims submitted outside the category window', function () {
    $this->category->update(['submission_window_days' => 10]);

    expect(fn () => $this->service->submit(
        $this->dealership,
        $this->dealer,
        claimPayload($this->category, ['event_date' => now()->subDays(20)->toDateString()]),
        claimDocuments(),
    ))->toThrow(ValidationException::class, 'within 10 days');
});

it('approves a claim, records the decision and notifies the dealership', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    $approved = $this->service->approve($claim, $this->admin, 550_000, 'Approved at the agreed rate.');

    expect($approved->status)->toBe(ClaimStatus::Approved)
        ->and($approved->approved_amount_cents)->toBe(550_000)
        ->and($approved->reviewer->is($this->admin))->toBeTrue()
        ->and($approved->reviewed_at)->not->toBeNull()
        ->and($approved->activities()->where('type', 'claim_approved')->exists())->toBeTrue();

    Notification::assertSentTo($this->dealer, ClaimStatusChangedNotification::class);
});

it('does not approve above the expected reimbursement', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    expect(fn () => $this->service->approve($claim, $this->admin, 600_001))
        ->toThrow(ValidationException::class, 'cannot exceed');
});

it('requests information and moves the claim back to the dealership', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    $updated = $this->service->requestInformation($claim, $this->admin, 'Please send a clearer proof of payment.');

    expect($updated->status)->toBe(ClaimStatus::InfoRequested)
        ->and($updated->decision_notes)->toContain('clearer proof')
        ->and($updated->comments()->count())->toBe(1);

    Notification::assertSentTo($this->dealer, ClaimStatusChangedNotification::class);
});

it('rejects a claim with a reason', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    $updated = $this->service->reject($claim, $this->admin, 'The activity falls outside the approved campaign.');

    expect($updated->status)->toBe(ClaimStatus::Rejected)
        ->and($updated->approved_amount_cents)->toBeNull()
        ->and($updated->decision_notes)->toContain('outside the approved campaign');

    Notification::assertSentTo($this->dealer, ClaimStatusChangedNotification::class);
});

it('resubmits a claim after the dealership supplies requested documents', function () {
    $this->category->update(['requires_photos' => true]);
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), [
        ...claimDocuments(),
        ['type' => ClaimDocument::TYPE_PHOTO, 'file' => UploadedFile::fake()->image('event.jpg')],
    ]);

    $this->service->requestInformation($claim, $this->admin, 'Please upload a second event photograph.');

    $claim->documents()->where('type', ClaimDocument::TYPE_PHOTO)->delete();

    expect(fn () => $this->service->resubmit($claim->fresh(), $this->dealer, 'Added the photo.'))
        ->toThrow(ValidationException::class, 'Still required');

    $updated = $this->service->resubmit($claim->fresh(), $this->dealer, 'Added the photo.', [
        ['type' => ClaimDocument::TYPE_PHOTO, 'file' => UploadedFile::fake()->image('event-2.jpg')],
    ]);

    expect($updated->status)->toBe(ClaimStatus::Submitted)
        ->and($updated->decision_notes)->toBeNull()
        ->and($updated->comments()->where('body', 'Added the photo.')->exists())->toBeTrue();

    Notification::assertSentTo($this->admin, ClaimSubmittedNotification::class);
});

it('marks an approved claim as reimbursed and updates budget figures', function () {
    BudgetAllocation::factory()->create([
        'dealership_id' => $this->dealership->id,
        'year' => now()->year,
        'allocated_cents' => 5_000_000,
    ]);

    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());
    $this->service->approve($claim, $this->admin, 600_000);

    expect($this->dealership->fresh()->outstandingReimbursementCents(now()->year))->toBe(600_000);

    $paid = $this->service->markPaid($claim->fresh(), $this->admin, 'PAY-2026-001');

    expect($paid->status)->toBe(ClaimStatus::Paid)
        ->and($paid->paid_at)->not->toBeNull()
        ->and($this->dealership->fresh()->outstandingReimbursementCents(now()->year))->toBe(0)
        ->and($this->dealership->fresh()->reimbursedCents(now()->year))->toBe(600_000);

    Notification::assertSentTo($this->dealer, ClaimStatusChangedNotification::class);
});

it('notifies the other party when a comment is added', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    $this->service->addComment($claim, $this->admin, 'We are reviewing the invoice now.');

    expect(ClaimComment::query()->count())->toBe(1)
        ->and(ClaimActivity::query()->where('type', 'comment_added')->exists())->toBeTrue();

    Notification::assertSentTo($this->dealer, ClaimCommentAddedNotification::class);
});

it('only lets administrators review claims', function () {
    $claim = $this->service->submit($this->dealership, $this->dealer, claimPayload($this->category), claimDocuments());

    expect(fn () => $this->service->approve($claim, $this->dealer, 500_000))
        ->toThrow(ValidationException::class, 'administrators');
});
