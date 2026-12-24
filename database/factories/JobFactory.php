<?php

namespace Database\Factories;

use App\Enums\ExperienceLevel;
use App\Enums\JobStatus;
use App\Models\Job;
use App\Models\Employer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Job>
 */
class JobFactory extends Factory
{

    public function configure(): static
    {
        return $this->afterMaking(function (Job $job) {
            if ($job->company_id === null && $job->employer_id !== null) {
                $employer = Employer::findOrFail($job->employer_id);
                $job->company_id = $employer->company_id;
                $job->created_by ??= $employer->user_id;
            }
        });
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => JobStatus::Draft, 'published_at' => null,
            'closed_at' => null, 'expires_at' => null,
        ]);
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Existing tests and demo fixtures represent publicly advertised jobs.
            'status' => JobStatus::Published,
            'published_at' => now(),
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
