<?php

namespace Database\Factories;

use App\Models\BudgetAllocation;
use App\Models\Dealership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BudgetAllocation>
 */
class BudgetAllocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'dealership_id' => Dealership::factory(),
            'year' => now()->year,
            'allocated_cents' => 10_000_000,
        ];
    }
}
