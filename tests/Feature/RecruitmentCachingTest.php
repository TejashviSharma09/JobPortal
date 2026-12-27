<?php

namespace Tests\Feature;

use App\Actions\JobLifecycle;
use App\Actions\SubmitJobApplication;
use App\Actions\TransitionApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\Employer;
use App\Models\Job;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use App\Services\PublicJobCatalogue;
use App\Services\RecruitmentCache;
use Illuminate\Auth\Access\AuthorizationException;
// use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\FreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RecruitmentCachingTest extends TestCase
{
    // use DatabaseMigrations;
    use FreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['recruitment_cache.enabled' => true, 'recruitment_cache.store' => 'array']);
        Queue::fake();
        Storage::fake('private');
    }

    public function test_cache_aside_hit_ttl_invalidation_and_late_fill(): void
    {
        $cache = app(RecruitmentCache::class);
        $loads = 0;
        $load = function () use (&$loads) { return [++$loads]; };
        $this->assertSame([1], $cache->remember('test', 2, $load));
        $this->assertSame([1], $cache->remember('test', 2, $load));
        $this->travel(3)->seconds();
        $this->assertSame([2], $cache->remember('test', 2, $load));
        $cache->invalidate('test');
        $this->assertSame([3], $cache->remember('test', 2, $load));
        // Simulate an invalidation between loading data and writing the old key.
        $cache->invalidate('test');
        $cache->remember('test', 2, function () use ($cache) {
            $cache->invalidate('test');

            return ['late'];
        });
        $this->assertSame([4], $cache->remember('test', 2, $load));
        $this->travelBack();
    }

    public function test_lock_contention_and_rollback_never_populate_shared_cache(): void
    {
        $cache = app(RecruitmentCache::class);
        $cache->invalidate('lock-test');
        $store = Cache::store('array');
        $generation = $store->get('recruitment:v1:lock-test:generation');
        $lock = $store->lock('recruitment:v1:lock-test:'.$generation.':fill', 15);
        $this->assertTrue($lock->get());
        try {
            $this->assertSame(['fallback'], $cache->remember('lock-test', 60, fn () => ['fallback']));
            $this->assertSame(1, $cache->stats()['fallbacks']);
        } finally {
            $lock->release();
        }
        $this->assertSame(['filled'], $cache->remember('lock-test', 60, fn () => ['filled']));
        DB::beginTransaction();
        try {
            $this->assertSame(['uncommitted'], $cache->remember('lock-test', 60, fn () => ['uncommitted']));
        } finally {
            DB::rollBack();
        }
        $this->assertSame(['filled'], $cache->remember('lock-test', 60, fn () => ['wrong']));
    }

    public function test_public_cache_rechecks_visibility_and_committed_publication(): void
    {
        $owner = User::factory()->create();
        $employer = Employer::factory()->for($owner)->create();
        $job = Job::factory()->for($employer)->create();
        $draft = Job::factory()->for($employer)->draft()->create();
        $expiring = Job::factory()->for($employer)->create(['expires_at' => now()->addSeconds(5)]);
        $catalogue = app(PublicJobCatalogue::class);
        $this->assertEqualsCanonicalizing([$job->id, $expiring->id], $catalogue->page([], 1)->pluck('id')->all());
        $this->assertSame([$expiring->id], $catalogue->related($job)->pluck('id')->all());
        $cache = app(RecruitmentCache::class);
        $generation = Cache::store('array')->get('recruitment:v1:public:catalogue:generation');

        DB::beginTransaction();
        try {
            app(JobLifecycle::class)->publish($owner, $draft, null);
        } finally {
            DB::rollBack();
        }
        $this->assertSame($generation, Cache::store('array')->get('recruitment:v1:public:catalogue:generation'));
        $this->assertSame(JobStatus::Draft, $draft->fresh()->status);
        app(JobLifecycle::class)->publish($owner, $draft, null);
        $this->assertNotSame($generation, Cache::store('array')->get('recruitment:v1:public:catalogue:generation'));
        $this->assertContains($draft->id, $catalogue->page([], 1)->pluck('id')->all());
        $this->assertContains($draft->id, $catalogue->related($job)->pluck('id')->all());

        $this->travel(6)->seconds();
        // Expiry has no event, and a bulk close can bypass events: neither leaks.
        Job::whereKey($draft->id)->update(['status' => JobStatus::Closed->value, 'closed_at' => now()]);
        $this->assertSame([$job->id], $catalogue->page([], 1)->pluck('id')->all());
        $this->assertEmpty($catalogue->related($job));
        $this->assertGreaterThan(0, $cache->stats()['hits']);
        $this->travelBack();
        app(JobLifecycle::class)->close($owner, $job);
        $this->assertNotContains($job->id, $catalogue->page([], 1)->pluck('id')->all());
    }

    public function test_dashboard_is_tenant_scoped_authorized_and_invalidated_on_transitions(): void
    {
        $owner = User::factory()->create();
        $job = Job::factory()->for(Employer::factory()->for($owner))->create();
        $other = User::factory()->create();
        $foreign = Job::factory()->for(Employer::factory()->for($other))->create();
        $company = $job->company()->firstOrFail();
        $foreignCompany = $foreign->company()->firstOrFail();
        $candidate = User::factory()->create();
        $queries = app(CompanyRecruitmentQueries::class);
        $this->assertSame(0, $queries->cachedCompanyCounts($owner, $company)['applications']);
        $this->assertSame(0, $queries->cachedCompanyCounts($other, $foreignCompany)['applications']);
        $application = app(SubmitJobApplication::class)->execute($candidate, $job, ['expected_salary' => 50000],
            UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf'));
        $this->assertSame(1, $queries->cachedCompanyCounts($owner, $company)['applications']);
        $this->assertSame(0, $queries->cachedCompanyCounts($other, $foreignCompany)['applications']);
        app(TransitionApplicationStatus::class)->execute($owner, $application, ApplicationStatus::Applied, ApplicationStatus::UnderReview);
        $this->assertSame(1, $queries->cachedCompanyCounts($owner, $company)['statuses']['under_review']);
        $this->assertSame($queries->companyCounts($owner, $company), $queries->cachedCompanyCounts($owner, $company));
        try {
            $queries->cachedCompanyCounts($other, $company);
            $this->fail('Cross-tenant cache read allowed.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
        $company->memberships()->where('user_id', $owner->id)->update(['status' => 'suspended']);
        $this->expectException(AuthorizationException::class);
        $queries->cachedCompanyCounts($owner, $company);
    }

    public function test_cache_failure_falls_back_and_loader_errors_are_not_retried(): void
    {
        Cache::shouldReceive('store')->with('array')->andThrow(new RuntimeException('Cache offline'));
        $cache = app(RecruitmentCache::class);
        $loads = 0;
        $this->assertSame([42], $cache->remember('test', 30, function () use (&$loads) {
            $loads++;

            return [42];
        }));
        $this->assertSame(1, $loads);
        $cache->invalidate('test'); // Outage cannot break post-commit writes.
        try {
            $cache->remember('test', 30, function () use (&$loads) {
                $loads++;
                throw new RuntimeException('SQL failed');
            });
            $this->fail('SQL errors must propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SQL failed', $exception->getMessage());
            $this->assertSame(2, $loads);
        }
    }
}
