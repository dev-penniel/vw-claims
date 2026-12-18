<?php

use App\Enums\ClaimStatus;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    Setting::set('financial_year', now()->year);
});

function platformAdmin(): User
{
    return User::factory()->admin()->create();
}

function platformDealership(): array
{
    $dealership = Dealership::factory()->create();
    $user = User::factory()->forDealership($dealership)->create();

    return [$dealership, $user];
}

it('renders the administration pages for an administrator', function () {
    $admin = platformAdmin();
    [$dealership] = platformDealership();
    BudgetAllocation::factory()->create(['dealership_id' => $dealership->id, 'year' => now()->year]);
    $claim = Claim::factory()->for($dealership)->for($admin, 'submitter')->create();

    $this->actingAs($admin);

    foreach ([
        route('admin.dashboard'),
        route('admin.claims.index'),
        route('admin.claims.show', $claim),
        route('admin.dealerships.index'),
        route('admin.dealerships.show', $dealership),
        route('admin.categories.index'),
        route('admin.settings'),
        route('admin.reports'),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

it('renders the dealership pages for a dealership user', function () {
    [$dealership, $dealer] = platformDealership();
    BudgetAllocation::factory()->create(['dealership_id' => $dealership->id, 'year' => now()->year]);
    $claim = Claim::factory()->for($dealership)->for($dealer, 'submitter')->create();

    $this->actingAs($dealer);

    foreach ([
        route('portal.dashboard'),
        route('portal.claims.index'),
        route('portal.claims.create'),
        route('portal.claims.show', $claim),
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

it('prevents role crossover', function () {
    $admin = platformAdmin();
    [$dealership, $dealer] = platformDealership();

    $this->actingAs($dealer)->get(route('admin.dashboard'))->assertForbidden();
    $this->actingAs($admin)->get(route('portal.dashboard'))->assertForbidden();
});

it('scopes claims to the dealership', function () {
    [$dealership, $dealer] = platformDealership();
    [$otherDealership] = platformDealership();
    $otherClaim = Claim::factory()->for($otherDealership)->create();

    $this->actingAs($dealer)->get(route('portal.claims.show', $otherClaim))->assertForbidden();
});

it('redirects guests to the login page', function () {
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
});

it('calculates dealership budget position', function () {
    [$dealership, $dealer] = platformDealership();

    BudgetAllocation::factory()->create([
        'dealership_id' => $dealership->id,
        'year' => now()->year,
        'allocated_cents' => 10_000_000,
    ]);

    Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'event_date' => now()->subDays(10),
        'status' => ClaimStatus::Approved,
        'expected_reimbursement_cents' => 200_000,
        'approved_amount_cents' => 200_000,
        'expenditure_cents' => 400_000,
    ]);

    Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'event_date' => now()->subDays(5),
        'status' => ClaimStatus::Submitted,
        'expected_reimbursement_cents' => 100_000,
        'approved_amount_cents' => null,
        'expenditure_cents' => 200_000,
    ]);

    expect($dealership->allocatedCents(now()->year))->toBe(10_000_000)
        ->and($dealership->approvedExpenditureCents(now()->year))->toBe(400_000)
        ->and($dealership->committedExpenditureCents(now()->year))->toBe(200_000)
        ->and($dealership->remainingCents(now()->year))->toBe(9_400_000)
        ->and($dealership->utilisationPercentage(now()->year))->toBe(6.0);
});

it('exports claims and the annual report as CSV', function () {
    $admin = platformAdmin();
    [$dealership, $dealer] = platformDealership();
    Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'reference' => 'VWSA-'.now()->year.'-8001',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.claims.export'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $this->get(route('admin.reports.export'))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $dealerExport = $this->actingAs($dealer)->get(route('portal.claims.export'))->assertOk();

    expect($dealerExport->streamedContent())->toContain('VWSA-'.now()->year.'-8001');
});

it('exports an individual claim record', function () {
    $admin = platformAdmin();
    [$dealership, $dealer] = platformDealership();
    $claim = Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'reference' => 'VWSA-'.now()->year.'-8002',
    ]);

    $record = $this->actingAs($admin)
        ->get(route('claims.record', $claim))
        ->assertOk();

    expect($record->streamedContent())->toContain('VWSA-'.now()->year.'-8002');
});

it('prevents a dealership from downloading another dealership claim record', function () {
    [, $dealer] = platformDealership();
    [$otherDealership, $otherDealer] = platformDealership();
    $claim = Claim::factory()->for($otherDealership)->for($otherDealer, 'submitter')->create();

    $this->actingAs($dealer)
        ->get(route('claims.record', $claim))
        ->assertForbidden();
});

it('renders key content on the dashboard and claims screens', function () {
    $admin = platformAdmin();
    [$dealership, $dealer] = platformDealership();
    $claim = Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'reference' => 'VWSA-'.now()->year.'-8003',
        'title' => 'Regional brand activation',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertSee('Administration dashboard')
        ->assertSee('Review queue');

    $this->actingAs($admin)
        ->get(route('admin.claims.show', $claim))
        ->assertSee('VWSA-'.now()->year.'-8003')
        ->assertSee('Regional brand activation')
        ->assertSee('Audit trail');

    $this->actingAs($dealer)
        ->get(route('portal.dashboard'))
        ->assertSee('Dealership dashboard')
        ->assertSee('Annual allocation');

    $this->actingAs($dealer)
        ->get(route('portal.claims.index'))
        ->assertSee('My claims')
        ->assertSee('VWSA-'.now()->year.'-8003');
});

it('applies the topbar search term to the claims register', function () {
    $admin = platformAdmin();
    [$dealership, $dealer] = platformDealership();

    Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'reference' => 'VWSA-'.now()->year.'-8101',
        'title' => 'Coastal brand activation',
    ]);

    Claim::factory()->for($dealership)->for($dealer, 'submitter')->create([
        'reference' => 'VWSA-'.now()->year.'-8102',
        'title' => 'Highveld golf day',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.claims.index', ['q' => 'Coastal']))
        ->assertOk()
        ->assertSee('VWSA-'.now()->year.'-8101')
        ->assertDontSee('VWSA-'.now()->year.'-8102');
});
