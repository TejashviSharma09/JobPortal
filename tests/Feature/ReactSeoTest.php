<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class ReactSeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo.indexable' => true, 'seo.frontend' => 'react', 'seo.origin' => 'https://jobs.example.test']);
        Cache::forget('seo:sitemap-counts:v1');
    }

    public function test_public_job_has_initial_html_and_safe_json_ld(): void
    {
        $location = Location::query()->create(['city' => 'Jaipur', 'region' => 'Rajasthan', 'country_code' => 'IN']);
        $job = Job::factory()->create([
            'location_id' => $location->id, 'title' => 'Laravel Engineer',
            'description' => 'Build APIs </script><script>alert(1)</script>',
            'expires_at' => now()->addWeek(),
        ]);
        $this->getJson('/api/v1/seo/page?path=/jobs/'.$job->id)
            ->assertOk()->assertJsonPath('data.canonical', 'https://jobs.example.test/jobs/'.$job->id)
            ->assertJsonPath('data.structured_data.1.@type', 'JobPosting')
            ->assertJsonPath('data.robots', 'index,follow');
        $this->get('/seo/render/jobs/'.$job->id)
            ->assertOk()->assertSee('Laravel Engineer')
            ->assertSee('application/ld+json', false)
            ->assertDontSee('</script><script>alert(1)</script>', false)
            ->assertHeader('X-Robots-Tag', 'index,follow');
        $this->get('/seo/render/jobs/'.$job->id.'/old-title')
            ->assertStatus(301)->assertHeader('Location', '/jobs/'.$job->id);
    }

    public function test_private_and_expired_jobs_are_indistinguishable_from_missing_jobs(): void
    {
        $draft = Job::factory()->draft()->create(['title' => 'Confidential draft']);
        $expired = Job::factory()->create(['title' => 'Expired listing', 'expires_at' => now()->subMinute()]);
        foreach ([$draft, $expired] as $job) {
            $this->get('/seo/render/jobs/'.$job->id)->assertNotFound()
                ->assertHeader('X-Robots-Tag', 'noindex,nofollow')->assertDontSee($job->title);
            $this->getJson('/api/v1/seo/page?path=/jobs/'.$job->id)->assertNotFound();
        }
        $public = Job::factory()->create();
        $this->get('/seo/sitemap-jobs-1.xml')->assertOk()
            ->assertSee('/jobs/'.$public->id.'<', false)
            ->assertDontSee('/jobs/'.$draft->id.'<', false)
            ->assertDontSee('/jobs/'.$expired->id.'<', false);
    }

    public function test_filtered_hindi_and_staging_are_not_indexable(): void
    {
        $this->get('/seo/render/jobs?q=php')->assertOk()->assertHeader('X-Robots-Tag', 'noindex,follow');
        $this->get('/seo/render/hi/jobs')->assertOk()->assertSee('lang="hi"', false)
            ->assertHeader('X-Robots-Tag', 'noindex,follow');
        $this->get('/seo/sitemap.xml')->assertOk()->assertSee('https://jobs.example.test/sitemap-pages.xml');
        $this->get('/seo/robots.txt')->assertSee('Sitemap: https://jobs.example.test/sitemap.xml');
        config(['seo.hindi_listing_indexable' => true]);
        $this->getJson('/api/v1/seo/page?path=/hi/jobs')->assertOk()
            ->assertJsonPath('data.canonical', 'https://jobs.example.test/hi/jobs')
            ->assertJsonPath('data.alternates.en', 'https://jobs.example.test/jobs')
            ->assertJsonPath('data.alternates.hi', 'https://jobs.example.test/hi/jobs');
        config(['seo.indexable' => false]);
        $this->get('/seo/render/jobs')->assertOk()->assertHeader('X-Robots-Tag', 'noindex,follow');
        $this->get('/seo/sitemap.xml')->assertNotFound();
        $this->get('/seo/robots.txt')->assertDontSee('Sitemap:');
    }
}
