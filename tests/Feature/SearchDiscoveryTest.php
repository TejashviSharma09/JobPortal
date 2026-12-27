<?php

namespace Tests\Feature;

use App\Enums\CandidateVisibility;
use App\Jobs\GenerateJobRecommendations;
use App\Jobs\SendSavedSearchAlert;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Location;
use App\Models\SavedSearch;
use App\Models\Skill;
use App\Models\User;
use App\Notifications\SavedSearchAlert;
use App\Services\PublicJobCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class SearchDiscoveryTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role = 'recruiter', string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function job(array $data = []): Job
    {
        return Job::factory()->create($data + ['company_id' => Company::factory()->create()->id, 'employer_id' => null]);
    }

    public function test_combined_filters_and_structured_salary_never_include_hidden_or_incomparable_jobs(): void
    {
        $this->withoutVite();
        $skills = Skill::factory()->count(2)->create();
        $location = Location::factory()->create();
        $data = [
            'title' => 'PHP Engineer', 'work_arrangement' => 'remote', 'employment_type' => 'full_time',
            'experience' => 'senior', 'location_id' => $location->id, 'salary_min' => 80000,
            'salary_max' => 120000, 'currency' => 'INR', 'salary_period' => 'monthly',
        ];
        $match = $this->job($data);
        $match->skills()->attach($skills->modelKeys());
        foreach ([
            ['currency' => 'USD'], ['salary_period' => 'annually'], ['work_arrangement' => 'hybrid'],
            ['salary_min' => 140000, 'salary_max' => 160000], ['status' => 'draft'],
            ['expires_at' => now()->subMinute()], ['salary_min' => null, 'salary_max' => null, 'currency' => null, 'salary_period' => null],
        ] as $different) {
            $this->job($different + $data)->skills()->attach($skills->modelKeys());
        }
        $this->job($data)->skills()->attach($skills->first()->id);
        $archived = $this->job($data);
        $archived->skills()->attach($skills->modelKeys());
        $archived->delete();
        $filters = [
            'search' => 'PHP', 'work_arrangement' => 'remote', 'employment_type' => 'full_time',
            'experience' => 'senior', 'location_id' => $location->id, 'salary_from' => 100000,
            'salary_to' => 130000, 'currency' => 'inr', 'salary_period' => 'monthly', 'skills' => $skills->modelKeys(),
        ];
        $this->get(route('jobs.index', $filters))->assertOk()->assertViewHas('jobs', fn ($jobs) => $jobs->pluck('id')->all() === [$match->id]);
        $this->getJson(route('jobs.index', ['salary_from' => 100]))->assertUnprocessable();
        $this->getJson(route('jobs.index', ['min_salary' => 1, 'currency' => 'INR', 'salary_period' => 'monthly']))->assertUnprocessable();
        $this->getJson(route('jobs.index', ['salary_from' => 100, 'salary_to' => 50, 'currency' => 'INR', 'salary_period' => 'monthly']))->assertUnprocessable();
        $this->getJson(route('jobs.index', ['skills' => [999999]]))->assertUnprocessable();
    }

    public function test_filtered_pagination_keeps_query_parameters_and_publication_scope(): void
    {
        $skill = Skill::factory()->create();
        Job::factory()->count(17)->create(['company_id' => Company::factory()->create()->id, 'employer_id' => null, 'work_arrangement' => 'hybrid'])
            ->each(fn ($job) => $job->skills()->attach($skill->id));
        $filters = ['work_arrangement' => 'hybrid', 'skills' => [$skill->id]];
        $page = app(PublicJobCatalogue::class)->page($filters, 2);
        $this->assertSame(17, $page->total());
        $this->assertCount(2, $page->items());
        $this->assertStringContainsString('work_arrangement=hybrid', $page->url(1));
    }

    public function test_job_skills_and_work_arrangement_can_be_saved_and_duplicated(): void
    {
        $company = Company::factory()->create();
        $actor = $this->member($company, 'owner');
        $skill = Skill::factory()->create();
        $this->actingAs($actor)->post(route('employer-job-post.store'), [
            'company_id' => $company->id, 'title' => 'Skills job', 'description' => 'Role',
            'salary' => 50000, 'location' => 'Jaipur', 'experience' => 'entry', 'category' => 'IT',
            'work_arrangement' => 'hybrid', 'employment_type' => 'full_time', 'skills' => [$skill->id],
        ])->assertRedirect();
        $source = $company->jobs()->sole();
        $this->assertSame('hybrid', $source->work_arrangement->value);
        $copy = app(\App\Actions\DuplicateJob::class)->execute($actor, $source);
        $this->assertSame([$skill->id], $copy->skills()->pluck('skills.id')->all());
        $this->assertSame('hybrid', $copy->work_arrangement->value);
    }

    public function test_candidate_search_respects_live_visibility_verification_role_and_filters(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $recruiter = $this->member($company);
        $skill = Skill::factory()->create();
        $location = Location::factory()->create();
        $base = ['visibility' => CandidateVisibility::Recruiters, 'experience_months' => 48, 'location_id' => $location->id];
        $match = CandidateProfile::factory()->create($base + ['headline' => 'Visible engineer']);
        $private = CandidateProfile::factory()->create(['visibility' => CandidateVisibility::Private, 'headline' => 'Private engineer'] + $base);
        $unverified = CandidateProfile::factory()->for(User::factory()->unverified(), 'user')->create($base + ['headline' => 'Unverified engineer']);
        $junior = CandidateProfile::factory()->create(['experience_months' => 12, 'headline' => 'Junior engineer'] + $base);
        foreach ([$match, $private, $unverified, $junior] as $profile) {
            $profile->skills()->attach($skill->id);
        }
        $url = route('recruiter-candidates.index', ['company' => $company, 'skills' => [$skill->id], 'location_id' => $location->id, 'min_months' => 36]);
        $this->actingAs($recruiter)->get($url)->assertOk()->assertSee('Visible engineer')
            ->assertDontSee('Private engineer')->assertDontSee('Unverified engineer')->assertDontSee('Junior engineer')
            ->assertDontSee($match->user()->first()->email);
        $match->update(['visibility' => CandidateVisibility::Private]);
        $this->get($url)->assertOk()->assertDontSee('Visible engineer');
        foreach ([$this->member($company, 'viewer'), $this->member($company, 'recruiter', 'suspended'), $this->member(Company::factory()->create())] as $denied) {
            $this->actingAs($denied)->get($url)->assertForbidden();
        }
    }

    public function test_saved_searches_are_owner_scoped_and_validate_filters_and_revisions(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('saved-searches.store'), ['name' => 'Remote', 'work_arrangement' => 'remote', 'alerts_enabled' => 1, 'user_id' => 999])->assertRedirect();
        $search = SavedSearch::sole();
        $this->assertEquals($owner->id, $search->user_id);
        $this->assertSame(['work_arrangement' => 'remote'], $search->filters);
        $this->postJson(route('saved-searches.store'), ['name' => 'Empty'])->assertUnprocessable();
        $this->postJson(route('saved-searches.store'), ['name' => 'Bad', 'work_arrangement' => 'unknown'])->assertUnprocessable();
        $this->patchJson(route('saved-searches.update', $search->id), ['name' => 'Stale', 'revision' => 2, 'alerts_enabled' => false])->assertUnprocessable();
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('saved-searches.index'))->assertOk()->assertDontSee('Remote');
        $this->patchJson(route('saved-searches.update', $search->id), ['name' => 'Stolen', 'revision' => 1, 'alerts_enabled' => false])->assertNotFound();
        $this->deleteJson(route('saved-searches.destroy', $search->id))->assertNotFound();
        $this->actingAs($owner)->patch(route('saved-searches.update', $search->id), ['name' => 'Renamed', 'revision' => 1, 'alerts_enabled' => 0])->assertRedirect();
        $this->assertFalse($search->fresh()->alerts_enabled);
        $this->assertNull($search->fresh()->next_alert_at);
        $this->delete(route('saved-searches.destroy', $search->id))->assertRedirect();
        $this->assertDatabaseCount('saved_searches', 0);
    }

    public function test_saved_search_alerts_scan_new_public_matches_once_and_ignore_stale_jobs(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-01 09:00:00', 'UTC'));
        $user = User::factory()->create();
        $this->job(['work_arrangement' => 'remote']);
        $this->actingAs($user)->post(route('saved-searches.store'), ['name' => 'Remote', 'work_arrangement' => 'remote', 'alerts_enabled' => 1])->assertRedirect();
        $search = SavedSearch::sole();
        Queue::fake([SendSavedSearchAlert::class]);
        $this->artisan('search:dispatch-alerts')->assertSuccessful();
        Queue::assertNotPushed(SendSavedSearchAlert::class);
        $this->travel(12)->hours();
        $this->job(['work_arrangement' => 'remote']);
        $this->job(['work_arrangement' => 'remote', 'status' => 'draft']);
        $this->job(['work_arrangement' => 'hybrid']);
        $this->travel(13)->hours();
        $this->artisan('search:dispatch-alerts')->assertSuccessful();
        Queue::assertPushed(SendSavedSearchAlert::class, fn ($job) => $job->searchId === $search->id && $job->queue === 'notifications');
        $job = new SendSavedSearchAlert($search->id, 1, $search->next_alert_at->format('Y-m-d H:i:s'));
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $this->assertSame(1, $search->fresh()->last_match_count);
        $this->assertSame(1, $user->notifications()->where('type', SavedSearchAlert::class)->count());
        $this->assertSame(1, $user->notifications()->first()->data['count']);
        $next = new SendSavedSearchAlert($search->id, 1, $search->fresh()->next_alert_at->format('Y-m-d H:i:s'));
        $this->patch(route('saved-searches.update', $search->id), ['name' => 'Remote', 'revision' => 1, 'alerts_enabled' => 0])->assertRedirect();
        $this->travel(2)->days();
        app()->call([$next, 'handle']);
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_recommendations_are_opt_in_ranked_by_skill_and_rechecked_live(): void
    {
        $this->withoutVite();
        $profile = CandidateProfile::factory()->create();
        $skills = Skill::factory()->count(2)->create();
        $profile->skills()->attach($skills->modelKeys());
        $best = $this->job(['title' => 'Best match']);
        $best->skills()->attach($skills->modelKeys());
        $lower = $this->job(['title' => 'Partial match']);
        $lower->skills()->attach($skills->first()->id);
        $hidden = $this->job(['title' => 'Hidden match', 'status' => 'draft']);
        $hidden->skills()->attach($skills->modelKeys());
        $applied = $this->job(['title' => 'Already applied']);
        $applied->skills()->attach($skills->modelKeys());
        JobApplication::factory()->for($applied)->for($profile->user()->first(), 'user')->create();

        $worker = new GenerateJobRecommendations($profile->id);
        app()->call([$worker, 'handle']);
        $this->assertDatabaseCount('candidate_job_recommendations', 0);
        $this->actingAs($profile->user()->first())->patch(route('recommendations.update'), ['enabled' => 1])->assertRedirect();
        Queue::fake([GenerateJobRecommendations::class]);
        $this->artisan('search:dispatch-recommendations')->assertSuccessful();
        Queue::assertPushed(GenerateJobRecommendations::class, fn ($job) => $job->profileId === $profile->id && $job->queue === 'default');
        app()->call([$worker, 'handle']);
        app()->call([$worker, 'handle']);
        $this->assertDatabaseCount('candidate_job_recommendations', 2);
        $this->get(route('recommendations.index'))->assertOk()->assertViewHas('jobs', fn ($jobs) => $jobs->pluck('id')->all() === [$best->id, $lower->id])
            ->assertDontSee('Hidden match')->assertDontSee('Already applied');
        $best->delete();
        $this->get(route('recommendations.index'))->assertOk()->assertDontSee('Best match');
        $this->patch(route('recommendations.update'), ['enabled' => 0])->assertRedirect();
        $this->assertDatabaseCount('candidate_job_recommendations', 0);
        app()->call([$worker, 'handle']);
        $this->assertDatabaseCount('candidate_job_recommendations', 0);
    }
}
