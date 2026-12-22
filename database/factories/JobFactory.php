<?php

namespace Database\Factories;

use App\Enums\ExperienceLevel;
use App\Models\Job;
use App\Models\Employer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employer_id' => Employer::factory(),
            "title" => fake()->jobTitle,
            "description" => fake()->paragraphs(3, true),
            "salary" => fake()->numberBetween(50_000, 150_000),
            "location" => fake()->city,
            "category" => fake()->randomElement(Job::$categories),
            // "experience" => fake()->randomElement(Job::$experience),
            "experience" => fake()->randomElement(ExperienceLevel::cases())->value,
        ];
    }
}
