<?php

namespace Database\Factories;

use App\Models\ActivityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ActivityCategory>
 */
class ActivityCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'reimbursement_percentage' => 50,
            'submission_window_days' => 45,
            'requires_invoice' => true,
            'requires_proof_of_payment' => true,
            'requires_photos' => false,
            'requires_screenshot' => false,
            'is_active' => true,
        ];
    }
}
