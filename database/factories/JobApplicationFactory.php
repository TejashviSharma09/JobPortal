<?php

namespace Database\Factories;

use App\Models\JobApplication;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobApplication>
 */
class JobApplicationFactory extends Factory
{

    public function configure(): static
    {
        return $this->afterCreating(function (JobApplication $application) {
            $history = $application->statusHistory()->make([
                'from_status' => null, 'to_status' => $application->status,
                'source' => 'fixture', 'occurred_at' => $application->created_at ?? now(),
            ]);
            $history->actor_id = $application->user_id;
            $history->saveOrFail();
        });
    }


    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_id' => Job::factory(),
            'user_id' => User::factory(),
            // "expected_salary" => fake()->numberBetween("4_000", "180_000)")
            "expected_salary" => fake()->numberBetween(4_000, 180_000)
        ];
    }
}
