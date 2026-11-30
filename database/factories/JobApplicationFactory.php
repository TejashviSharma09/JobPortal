<?php

namespace Database\Factories;

use App\Models\JobApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobApplication>
 */
class JobApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // "expected_salary" => fake()->numberBetween("4_000", "180_000)")
            "expected_salary" => fake()->numberBetween(4_000, 180_000)
        ];
    }
}
