<?php

namespace Database\Factories;

use App\Models\Employer;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employer>
 */
class EmployerFactory extends Factory
{

    public function configure(): static
    {
        return $this->afterCreating(function (Employer $employer) {
            if ($employer->company_id === null && $employer->user_id !== null) {
                $company = Company::factory()->create(['name' => $employer->company_name]);
                $company->users()->attach($employer->user_id, ['role' => 'owner', 'status' => 'active']);
                $employer->company()->associate($company);
                $employer->save();
            }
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
            'user_id' => User::factory(),
            "company_name" => fake()->company, 
        ];
    }
}
