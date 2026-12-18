<?php

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();

    $this->dealership = Dealership::factory()->create();
    $this->dealer = User::factory()->forDealership($this->dealership)->create();
    $this->admin = User::factory()->admin()->create();
    $this->category = ActivityCategory::factory()->create([
        'reimbursement_percentage' => 50,
        'requires_invoice' => true,
        'requires_proof_of_payment' => true,
        'requires_photos' => false,
        'requires_screenshot' => false,
    ]);
});

it('submits a claim through the dealership form', function () {
    Livewire::actingAs($this->dealer)
        ->test('pages::portal.claims.create')
        ->set('data.activity_category_id', (string) $this->category->id)
        ->set('data.title', 'Weekend test drive activation')
        ->set('data.description', 'A two-day activation at the dealership.')
        ->set('data.event_date', now()->subDays(3)->toDateString())
        ->set('data.supplier_name', 'Activation Partners')
        ->set('data.supplier_contact', 'events@example.com')
        ->set('data.expenditure', '12500')
        ->set('invoice', UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf'))
        ->set('proofOfPayment', UploadedFile::fake()->create('proof.pdf', 80, 'application/pdf'))
        ->call('submit')
        ->assertHasNoErrors();

    $claim = Claim::query()->sole();

    expect($claim->title)->toBe('Weekend test drive activation')
        ->and($claim->expenditure_cents)->toBe(1_250_000)
        ->and($claim->expected_reimbursement_cents)->toBe(625_000)
        ->and($claim->documents)->toHaveCount(2)
        ->and($claim->status)->toBe(ClaimStatus::Submitted);
});

it('shows validation errors when the dealership form is incomplete', function () {
    Livewire::actingAs($this->dealer)
        ->test('pages::portal.claims.create')
        ->set('data.title', '')
        ->call('submit')
        ->assertHasErrors(['data.title', 'data.activity_category_id', 'data.supplier_name', 'data.expenditure']);

    expect(Claim::query()->count())->toBe(0);
});

it('approves a claim through the administration review screen', function () {
    $claim = Claim::factory()->for($this->dealership)->for($this->dealer, 'submitter')->create([
        'activity_category_id' => $this->category->id,
        'status' => ClaimStatus::Submitted,
        'expenditure_cents' => 1_000_000,
        'expected_reimbursement_cents' => 500_000,
        'reimbursement_percentage' => 50,
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.claims.show', ['claim' => $claim])
        ->call('openApprove')
        ->set('approvedAmount', '4500')
        ->set('reviewNotes', 'Approved subject to the agreed rate.')
        ->call('approve')
        ->assertHasNoErrors();

    $claim->refresh();

    expect($claim->status)->toBe(ClaimStatus::Approved)
        ->and($claim->approved_amount_cents)->toBe(450_000)
        ->and($claim->decision_notes)->toBe('Approved subject to the agreed rate.');
});

it('requests information through the administration review screen', function () {
    $claim = Claim::factory()->for($this->dealership)->for($this->dealer, 'submitter')->create([
        'activity_category_id' => $this->category->id,
        'status' => ClaimStatus::Submitted,
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.claims.show', ['claim' => $claim])
        ->call('openRequestInfo')
        ->set('infoMessage', 'Please supply the supplier bank confirmation letter.')
        ->call('requestInfo')
        ->assertHasNoErrors();

    expect($claim->fresh()->status)->toBe(ClaimStatus::InfoRequested)
        ->and($claim->fresh()->comments()->count())->toBe(1);
});

it('filters the claim list by status and search term', function () {
    Claim::factory()->for($this->dealership)->for($this->dealer, 'submitter')->create([
        'reference' => 'VWSA-2026-9001',
        'title' => 'Golf day sponsorship',
        'status' => ClaimStatus::Rejected,
    ]);

    Claim::factory()->for($this->dealership)->for($this->dealer, 'submitter')->create([
        'reference' => 'VWSA-2026-9002',
        'title' => 'Digital campaign',
        'status' => ClaimStatus::Submitted,
    ]);

    Livewire::actingAs($this->dealer)
        ->test('pages::portal.claims.index')
        ->set('status', 'rejected')
        ->assertSee('VWSA-2026-9001')
        ->assertDontSee('VWSA-2026-9002')
        ->set('search', 'Digital')
        ->set('status', '')
        ->assertSee('VWSA-2026-9002')
        ->assertDontSee('VWSA-2026-9001');
});
