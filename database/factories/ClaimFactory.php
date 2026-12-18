<?php

namespace Database\Factories;

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\Claim;
use App\Models\Dealership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Claim>
 */
class ClaimFactory extends Factory
{
    public function definition(): array
    {
        $expenditure = fake()->numberBetween(250_000, 1_500_000);
        $percentage = 50;

        return [
            'reference' => 'VWSA-'.now()->year.'-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'dealership_id' => Dealership::factory(),
            'user_id' => User::factory(),
            'activity_category_id' => ActivityCategory::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'event_date' => now()->subDays(20)->toDateString(),
            'supplier_name' => fake()->company(),
            'supplier_contact' => fake()->email(),
            'expenditure_cents' => $expenditure,
            'reimbursement_percentage' => $percentage,
            'expected_reimbursement_cents' => (int) round($expenditure * $percentage / 100),
            'approved_amount_cents' => null,
            'status' => ClaimStatus::Submitted,
            'submitted_at' => now()->subDays(10),
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ClaimStatus::Approved,
            'approved_amount_cents' => $attributes['expected_reimbursement_cents'],
            'reviewed_at' => now()->subDays(3),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ClaimStatus::Paid,
            'approved_amount_cents' => $attributes['expected_reimbursement_cents'],
            'reviewed_at' => now()->subDays(5),
            'paid_at' => now()->subDays(2),
        ]);
    }

    public function infoRequested(): static
    {
        return $this->state(fn () => [
            'status' => ClaimStatus::InfoRequested,
            'reviewed_at' => now()->subDays(2),
            'decision_notes' => 'Please upload a clearer proof of payment.',
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => ClaimStatus::Rejected,
            'reviewed_at' => now()->subDays(2),
            'decision_notes' => 'Expenditure falls outside the approved activity category.',
        ]);
    }
}
