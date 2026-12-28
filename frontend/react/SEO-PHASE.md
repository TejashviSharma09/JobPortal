# JobPortal — React SEO
Base: main f3ae4f98e399a8f5d8218fac914e74eaf0d2f3fb.

## Architecture

- Laravel PublicSeo + SeoPage are the shared metadata contract for the React SPA
  and a future Next.js server. The public JSON endpoint is
  GET /api/v1/seo/page?path=/jobs/123&filtered=0.
- The React Nginx container rewrites public HTML requests to /seo/render/{path}
  on Laravel. Laravel renders a small, escaped public HTML shell with title,
  canonical, robots, social tags, JSON-LD, and public content. React replaces
  the shell on mount (not React hydration/SSR). Private workflows remain CSR.
- The shell loads /assets/app.js and /assets/app.css; Vite emits these stable
  entry names. Nginx revalidates both, while lazy chunks remain content-hashed.
  Deploy an entire React image atomically; do not replace individual assets.
- Public pages are uncached to honor expiry/moderation immediately. Sitemap
  index counts cache for 60 seconds; sitemap contents are always live.
- Existing /jobs/{id} and /companies/{id} are stable canonical routes. Slug
  aliases /jobs/{id}/{slug} redirect to numeric URLs. Filter/sort/search and
  paginated listing variants are noindex,follow with a clean canonical.
- Unpublished, expired, moderated, deleted and nonexistent jobs return the
  same 404; no private data or JobPosting markup. Company pages require at
  least one publicly visible job. Remote jobs and jobs without structured
  country/city data are not given JobPosting markup. No guessed salaries,
  employer logo, remote applicant locations or social preview images.
- SEO metadata and the public Hindi list route are localized. Employer
  content isn't translated. Hindi stays noindex by default. Opt in to
  hreflang (en, hi, x-default) only after genuine Hindi visible landing-page
  translation is ready; job/company language twins are not generated.
- Laravel's existing Blade workflows are untouched. If React is chosen as
  the primary public frontend, configure the public Blade deployment/edge
  to redirect matching public job URLs to the canonical React origin or set
  them noindex. Do not serve indexable identical catalogues on two origins.
  Next.js can consume the SEO endpoint in generateMetadata and render
  structured data on the server; switch the canonical origin at deployment.

## Configuration

Safe defaults: disabled indexing on Laravel and React Nginx. Backend .env:
```dotenv
SEO_INDEXABLE=false
SEO_PUBLIC_FRONTEND=react
SEO_PUBLIC_ORIGIN=https://jobs.example.com
SEO_HINDI_LISTING_INDEXABLE=false
SEO_GOOGLE_VERIFICATION=
SEO_GOOGLE_INDEXING_ENABLED=false
SEO_GOOGLE_SERVICE_ACCOUNT_FILE=
SEO_GOOGLE_INDEXING_DAILY_QUOTA=150
```
Set the **React container runtime** variable SEO_EDGE_INDEXABLE=false
for staging; explicitly set it to true only on the intended public
production origin. Likewise set SEO_INDEXABLE=true on the production
backend and rebuild/restart config and workers. These are runtime settings,
not VITE_ build values. If Phase 10A compose explicitly lists environment
variables, include SEO_EDGE_INDEXABLE in the React service's environment.
Protect staging with authentication/IP restrictions; noindex is not access
control. For production use an HTTPS canonical origin, with no path.

## Google Search Console and Indexing API

1. Verify the production origin in Search Console (DNS preferred or
   SEO_GOOGLE_VERIFICATION for the HTML tag); submit /sitemap.xml.
2. Validate live URLs in Rich Results Test and URL Inspection.
3. Enable Indexing API in Google Cloud; create a service account and grant
   it ownership of the Search Console property as Google requires.
4. Mount its JSON key read-only outside the document root on the Laravel
   queue worker, set SEO_GOOGLE_SERVICE_ACCOUNT_FILE, enable
   SEO_GOOGLE_INDEXING_ENABLED and restart workers. Never commit credentials.
5. Publish/close/expire/delete a test listing from normal lifecycle actions.
   JobSeoObserver queues ID-only, after-commit notifications. Worker rechecks
   current public state, serializes per URL, uses shared quota coordination
   and deduplicates successful identical notifications for seven days.
   Existing jobs can be dispatched individually through Tinker:
   App\Jobs\SyncGoogleJobIndex::dispatch(123);
   Do not bulk-submit all existing pages without checking quota and markup.
   Expiry notification depends on the existing jobs:expire scheduler;
   visibility itself changes at the expiration timestamp regardless.
   Company/location edits that do not save a Job require manual redispatch
   if they materially change its schema. API acceptance is not guaranteed
   indexing. Monitor failed jobs, quota and Search Console.
6. Guides: https://developers.google.com/search/docs/appearance/structured-data/job-posting
   and https://developers.google.com/search/apis/indexing-api/v3/quickstart

## Verification

```bash
php artisan config:clear
php artisan route:list --path=seo
php artisan test --filter=ReactSeoTest
php artisan test --filter=GoogleIndexingSeoTest
cd frontend/react
npm ci
npm test
npm run typecheck
npm run lint
npm run build
```
Existing CI automatically picks up feature tests and *.test.tsx UI tests.
After rebuilding and deploying the React Nginx image:
```bash
curl -si https://jobs.example.com/jobs
curl -si https://jobs.example.com/jobs/123
curl -si https://jobs.example.com/jobs/999999999
curl -si 'https://jobs.example.com/jobs?q=php'
curl -si https://jobs.example.com/candidate
curl -si https://jobs.example.com/hi/jobs
curl -si https://jobs.example.com/robots.txt
curl -si https://jobs.example.com/sitemap.xml
curl -si https://jobs.example.com/assets/app.js
```
On staging expect noindex; on active production expect index,follow only
on eligible public pages, 404 for unavailable records, clean canonicals,
and valid sitemap XML. Inspect HTML with JS disabled. Check Lighthouse
mobile and Search Console Core Web Vitals (LCP <= 2.5s, INP <= 200ms, CLS <=
0.1 at the 75th percentile). These are targets, not measured results.
React already lazy-loads routes and debounces search. Full React SSR,
ISR, hydration, verified production crawl/indexing, real Lighthouse and
CWV data, and live Google calls are not claimed by this patch.
