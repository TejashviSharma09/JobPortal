<?php

namespace App\Services\Seo;

use App\Models\Company;
use App\Models\Job;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class PublicSeo
{
    public function origin(): string
    {
        $origin = rtrim((string) config('seo.origin'), '/');
        $parts = parse_url($origin);
        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || empty($parts['host']) || array_intersect(['user', 'pass', 'path', 'query', 'fragment'], array_keys($parts))) {
            throw new InvalidArgumentException('SEO_PUBLIC_ORIGIN must be an absolute HTTP(S) origin without a path.');
        }

        return $origin;
    }

    public function active(): bool
    {
        return (bool) config('seo.indexable') && config('seo.frontend') === 'react';
    }

    public function url(string $path): string
    {
        return $this->origin().$path;
    }

    public function listing(bool $hindi = false, bool $filtered = false): SeoPage
    {
        $locale = $hindi ? 'hi' : 'en';
        $path = $hindi ? '/hi/jobs' : '/jobs';
        // Opt in only once visible Hindi landing-page content is genuinely translated.
        $translated = $this->active() && (bool) config('seo.hindi_listing_indexable');
        $index = $this->active() && (! $hindi || $translated) && ! $filtered;
        $alternates = $index && $translated ? [
            'en' => $this->url('/jobs'), 'hi' => $this->url('/hi/jobs'),
            'x-default' => $this->url('/jobs'),
        ] : [];
        return new SeoPage(
            $hindi ? 'नौकरियाँ खोजें | JobPortal' : 'Find jobs and career opportunities | JobPortal',
            $hindi ? 'नौकरियाँ खोजें और करियर के अवसर देखें।' : 'Explore current job openings and find your next career opportunity.',
            $this->url($hindi && $translated ? $path : '/jobs'),
            $index ? 'index,follow' : 'noindex,follow',
            $locale,
            $alternates,
            $index ? [['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'JobPortal', 'url' => $this->url($path)]] : [],
        );
    }

    public function job(int $id): ?Job
    {
        return Job::query()->publiclyVisible()->with(['company:id,name', 'locationRecord:id,city,region,country_code'])->find($id);
    }

    public function company(int $id): ?Company
    {
        return Company::query()->whereHas('jobs', fn ($q) => $q->publiclyVisible())->find($id);
    }

    public function jobPage(Job $job): SeoPage
    {
        $url = $this->url('/jobs/'.$job->id);
        $index = $this->active();
        $schema = $this->jobPosting($job);
        $structured = $index ? [$this->breadcrumbs($job->title, $url)] : [];
        if ($index && $schema !== null) {
            $structured[] = $schema;
        }

        return new SeoPage(
            $job->title.' at '.$job->company->name.' | JobPortal',
            $this->summary($job->description),
            $url, $index ? 'index,follow' : 'noindex,follow', 'en', [], $structured,
        );
    }

    public function companyPage(Company $company): SeoPage
    {
        $url = $this->url('/companies/'.$company->id);
        $index = $this->active();
        return new SeoPage(
            $company->name.' | JobPortal', $this->summary($company->description ?: $company->name),
            config('seo.frontend') === 'react' ? $url : null,
            $index ? 'index,follow' : 'noindex,follow', 'en', [],
            $index ? [
                ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $company->name, 'url' => $url],
                $this->breadcrumbs($company->name, $url),
            ] : [],
        );
    }

    public function missing(): SeoPage
    {
        // Never disclose whether a missing record is draft, moderated, expired or deleted.
        return new SeoPage('Page not found | JobPortal', '', null, 'noindex,nofollow', status: 404);
    }

    public function jobPosting(Job $job): ?array
    {
        $location = $job->locationRecord;
        // Do not invent a country, remote eligibility restriction or employer details.
        // Remote-only roles need explicit applicantLocationRequirements before markup.
        if (! $location?->country_code || ! $location->city || ! $job->company
            || $job->work_arrangement?->value === 'remote'
            || ! trim((string) $job->description) || ! trim((string) $job->title) || ! $job->published_at) {
            return null;
        }

        $data = [
            '@context' => 'https://schema.org', '@type' => 'JobPosting',
            'title' => $job->title, 'description' => nl2br(e($job->description)),
            'datePosted' => $job->published_at->toIso8601String(),
            'url' => $this->url('/jobs/'.$job->id),
            'identifier' => ['@type' => 'PropertyValue', 'name' => $job->company->name, 'value' => (string) $job->id],
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $job->company->name],
            'jobLocation' => ['@type' => 'Place', 'address' => array_filter([
                '@type' => 'PostalAddress', 'addressLocality' => $location->city,
                'addressRegion' => $location->region, 'addressCountry' => $location->country_code,
            ])],
        ];
        if ($job->expires_at) {
            $data['validThrough'] = $job->expires_at->toIso8601String();
        }

        return $data;
    }

    private function summary(?string $text): string
    {
        return Str::limit(Str::squish(strip_tags((string) $text)), 155, '…');
    }

    private function breadcrumbs(string $name, string $url): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Jobs', 'item' => $this->url('/jobs')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $url],
        ]];
    }
}
