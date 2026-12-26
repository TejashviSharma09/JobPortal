<?php

namespace Tests\Feature;

use App\Jobs\GenerateRecruitmentReport;
use App\Jobs\SendApplicationConfirmation;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Horizon\Horizon;
use Tests\TestCase;

class HorizonAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_recruiter_cannot_access_dashboard_api_or_retry(): void
    {
        $this->getJson(route('horizon.stats.index'))->assertUnauthorized();
        $this->postJson(route('horizon.retry-jobs.show', (string) Str::uuid()))->assertUnauthorized();

        $owner = User::factory()->create();
        Employer::factory()->for($owner)->create();
        $this->actingAs($owner)->get(route('horizon.index'))->assertForbidden();
        $this->getJson(route('horizon.stats.index'))->assertForbidden();
        $this->postJson(route('horizon.retry-jobs.show', (string) Str::uuid()))->assertForbidden();
    }

    public function test_verified_platform_admin_has_access_and_revocation_is_immediate(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();
        $this->actingAs($admin)->get(route('horizon.index'))->assertOk();
        $this->assertTrue(Gate::forUser($admin)->allows('viewHorizon'));

        // Do not trust a previously loaded admin model.
        User::whereKey($admin->id)->update(['is_platform_admin' => false]);
        $this->assertFalse(Gate::forUser($admin)->allows('viewHorizon'));
        $this->getJson(route('horizon.stats.index'))->assertForbidden();
        $this->postJson(route('horizon.retry-jobs.show', (string) Str::uuid()))->assertForbidden();
    }

    public function test_unverified_platform_admin_and_local_guest_are_denied(): void
    {
        $admin = User::factory()->unverified()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();
        $this->actingAs($admin)->getJson(route('horizon.stats.index'))->assertForbidden();

        $original = $this->app->environment();
        try {
            $this->app->instance('env', 'local');
            $guest = Request::create('/horizon');
            $guest->setUserResolver(fn () => null);
            $this->assertFalse(Horizon::check($guest));
            $guest->setUserResolver(fn () => $admin);
            $this->assertFalse(Horizon::check($guest));
        } finally {
            $this->app->instance('env', $original);
        }
    }

    public function test_supervisor_plan_timeouts_and_tags(): void
    {
        foreach (['local', 'staging', 'production'] as $env) {
            $queues = [];
            foreach (config("horizon.environments.{$env}") as $name => $override) {
                $plan = array_replace(config("horizon.defaults.{$name}"), $override);
                $this->assertSame('redis', $plan['connection']);
                $this->assertGreaterThan(60, $plan['timeout']);
                $this->assertLessThan(config('queue.connections.redis.retry_after'), $plan['timeout']);
                $queues = array_merge($queues, $plan['queue']);
            }
            $this->assertEqualsCanonicalizing(['notifications', 'default', 'reports'], $queues);
        }
        $this->assertSame(['recruitment', 'notifications', 'application-confirmation'],
            (new SendApplicationConfirmation(123, 456, 789, 321))->tags());
        $this->assertSame(['recruitment', 'reports', 'generate-report'],
            (new GenerateRecruitmentReport(987))->tags());
    }
}
