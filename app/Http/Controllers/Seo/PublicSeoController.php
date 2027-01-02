<?php

namespace App\Http\Controllers\Seo;

use App\Models\Company;
use App\Models\Job;
use App\Services\Seo\PublicSeo;
use App\Services\Seo\SeoPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class PublicSeoController
{
    public function __construct(private PublicSeo $seo) {}

    public function metadata(Request $request)
    {
        $input = $request->validate([
            'path' => ['required', 'string', 'max:250'],
            'filtered' => ['sometimes', 'boolean'],
        ]);
        [$page] = $this->resolve($input['path'], $request->boolean('filtered'));

        return response()->json(['data' => $page->toArray()], $page->status)
            ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function render(Request $request, string $path)
    {
        $path = '/'.rtrim($path, '/');
        // Stable numeric URLs across Blade, React and future Next.js.
        if (preg_match('~^/jobs/([1-9][0-9]{0,18})/[a-zA-Z0-9-]+$~D', $path, $matches)) {
            if ($this->seo->job((int) $matches[1])) {
                return response('', 301, ['Location' => '/jobs/'.$matches[1]]);
            }
        }
        [$page, $job, $company] = $this->resolve($path, $request->query() !== []);
        $jobs = $page->status === 200 && ($path === '/jobs' || $path === '/hi/jobs') && $request->query() === []
            ? Job::query()->publiclyVisible()->orderByDesc('published_at')->orderByDesc('id')->limit(15)->get(['id', 'title']) : collect();

        return response()->view('seo.react', compact('page', 'job', 'company', 'jobs'), $page->status)
            ->header('X-Robots-Tag', $page->robots)->header('Cache-Control', 'no-store');
    }

    private function resolve(string $path, bool $filtered): array
    {
        $job = $company = null;
        if (in_array($path, ['/jobs', '/hi/jobs'], true)) {
            $page = $this->seo->listing($path === '/hi/jobs', $filtered);
        } elseif (preg_match('~^/jobs/([1-9][0-9]{0,18})$~D', $path, $matches) && ($job = $this->seo->job((int) $matches[1]))) {
            $page = $this->seo->jobPage($job);
        } elseif (preg_match('~^/companies/([1-9][0-9]{0,18})$~D', $path, $matches) && ($company = $this->seo->company((int) $matches[1]))) {
            $page = $this->seo->companyPage($company);
        } else {
            $page = $this->seo->missing();
        }
        return [$page, $job, $company];
    }

    public function robots()
    {
        // Do not disallow private pages: crawlers must see their noindex headers.
        $body = "User-agent: *\nAllow: /\n";
        if ($this->seo->active()) {
            $body .= 'Sitemap: '.$this->seo->url('/sitemap.xml')."\n";
        }
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public function sitemap()
    {
        abort_unless($this->seo->active(), 404);
        // Only counts are cached. Actual URLs are always checked for current visibility.
        $counts = Cache::remember('seo:sitemap-counts:v1', 60, fn () => [
            'jobs' => Job::query()->publiclyVisible()->count(),
            'companies' => Company::query()->whereHas('jobs', fn ($q) => $q->publiclyVisible())->count(),
        ]);
        $urls = [$this->seo->url('/sitemap-pages.xml')];
        foreach ($counts as $type => $count) {
            for ($page = 1; $page <= (int) ceil($count / 1000); $page++) {
                $urls[] = $this->seo->url('/sitemap-'.$type.'-'.$page.'.xml');
            }
        }
        return $this->xml('sitemapindex', 'sitemap', $urls);
    }

    public function urls(string $type, ?string $page = null)
    {
        abort_unless($this->seo->active(), 404);
        if ($type === 'pages') {
            $urls = [$this->seo->url('/jobs')];
            if (config('seo.hindi_listing_indexable')) {
                $urls[] = $this->seo->url('/hi/jobs');
            }
            return $this->xml('urlset', 'url', $urls);
        }
        abort_unless(in_array($type, ['jobs', 'companies'], true) && ctype_digit((string) $page)
            && (int) $page >= 1 && (int) $page <= 50000, 404);
        $query = $type === 'jobs' ? Job::query()->publiclyVisible()
            : Company::query()->whereHas('jobs', fn ($q) => $q->publiclyVisible());
        $urls = $query->orderBy('id')->forPage((int) $page, 1000)->pluck('id')
            ->map(fn ($id) => $this->seo->url('/'.$type.'/'.$id))->all();
        abort_if($urls === [], 404);
        return $this->xml('urlset', 'url', $urls);
    }

    private function xml(string $root, string $element, array $urls)
    {
        $body = '<?xml version="1.0" encoding="UTF-8"?>'.'<'.$root.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $body .= '<'.$element.'><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></'.$element.'>';
        }
        return response($body.'</'.$root.'>', 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
