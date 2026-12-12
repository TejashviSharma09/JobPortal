<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\Employer;
use App\Models\Job;
use App\Models\User;

class InputValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic feature test example.
     */
    // public function test_example(): void
    // {
    //     $response = $this->get('/');

    //     $response->assertStatus(200);
    // }

    public function test_invalid_job_filters_are_rejected(): void
    {
        $this->getJson(route('jobs.index', [
            'search' => ['invalid'],
            'min_salary' => 100000,
            'max_salary' => 50000,
            'category' => 'invalid',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'search', 'max_salary', 'category',
            ]);
    }

    public function test_fractional_job_salary_is_rejected(): void
    {
        $user = User::factory()->create();

        Employer::factory()->for($user)->create();

        $this->actingAs($user)
            ->postJson(route('employer-job-post.store'), [
                'title' => 'Developer',
                'location' => 'Jaipur',
                'salary' => 50000.75,
                'description' => 'Job description',
                'experience' => 'senior',
                'category' => 'IT',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('salary');

        $this->assertDatabaseCount('job_listings', 0);
    }

    public function test_job_description_is_escaped(): void
    {
        $this->withoutVite();

        $job = Job::factory()
            ->for(Employer::factory()->for(User::factory()))
            ->create([
                'description' => '<script>alert(1)</script>',
            ]);

        $this->get(route('jobs.show', $job))
            ->assertOk()
            ->assertSee('<script>alert(1)</script>', true)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
