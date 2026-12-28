# JobPortal — Next.js phase

## Task 1 — Independent App Router frontend

Base: main c1eecbb472a0829cf621c07b20119dafaae4f2c1.
The React exit patch was not yet merged when this task started. Apply the
exit patch separately to restore its Laravel SEO routes and regression gate.
This task only adds a sibling frontend and CI; it works against the existing
public Laravel APIs without requiring those missing SEO endpoints.

### Run locally

Run the existing Laravel HTTP service first, then:

```bash
cd frontend/next
cp .env.example .env.local
npm ci
npm run dev
```

Open http://localhost:3000/jobs. React remains independently available at
http://localhost:5173 and Blade at the Laravel origin. Set LARAVEL_API_ORIGIN
to a trusted Laravel HTTP origin and REACT_FRONTEND_ORIGIN to the trusted
React origin. These are server-only runtime configuration values; do not use
NEXT_PUBLIC_ for private origins or credentials.

```bash
npm run check
npm start
```

The check runs lint, TypeScript, pure unit tests, a production build and an
HTTP smoke suite using a disposable fake Laravel server and the actual
Next standalone runtime. It verifies server-rendered HTML, filters, status
codes, assets and non-forwarding of cookies/Authorization headers without
requiring production services. It is not a live Laravel integration test.
The build does not require the backend; public pages render dynamically
on request. For local production start, override runtime origins in the
shell if needed; standalone mode loads runtime environment variables.

### Architecture decisions

- Next.js App Router, TypeScript, Tailwind CSS, ESLint, npm lockfile. ESLint 9 is pinned because the bundled Next lint plugins do not yet declare ESLint 10 support; upgrade after their peer ranges are compatible.
- Routes: / redirects to /jobs; /jobs, /jobs/[jobId],
  /companies/[companyId]. Existing numeric URLs are preserved.
- Server Components fetch anonymous Laravel v1 JSON directly with runtime
  Zod validation. The client accepts only fixed public GET paths; it does
  not accept user-supplied upstream URLs, follow redirects, or forward
  browser cookies or tokens. Backend authority is unchanged.
- Search, sort, work arrangement, location, skill, and bounded pagination
  use URL query parameters compatible with the React public workflow.
- No-store SSR protects against showing stale expired/moderated jobs.
  Actual Laravel 404 responses map to Next notFound(); invalid IDs also
  return 404. Other API problems fail closed with a generic error boundary.
- Metadata is intentionally noindex, nofollow for every route and HTTP
  response. No sitemap/JSON-LD/canonical cutover until the shared SEO
  backend is merged and the selected public origin is verified.
- Job detail links to the corresponding React job page for applications.
  Authenticated workflows remain in Blade/React; no fake Next login or
  client-side role checks masquerading as authorization.
- The three public Zod DTOs mirror existing React contracts for this task.
  Extract framework-neutral schemas and path helpers into a shared package
  during the API/auth task; do not import browser Axios or React Router
  hooks into Server Components.
- No parallel business logic, direct database access, new sessions or
  backend replacement inside Next.js. Laravel remains the system of record.

### Independent container

```bash
docker build -t jobportal-next:local .
docker run --rm --network YOUR_LARAVEL_NETWORK -p 127.0.0.1:3000:3000 \
  -e LARAVEL_API_ORIGIN=http://YOUR_LARAVEL_HTTP_SERVICE:80 \
  -e REACT_FRONTEND_ORIGIN=https://react.example.com jobportal-next:local
```

Use the existing trusted TLS edge and a separate hostname. Protect staging with edge authentication/IP controls; noindex is not access control. The container is
non-root; do not expose internal Laravel ports directly. The CI workflow
runs the check and Docker build but does not publish or deploy automatically.
Docker itself must be verified in CI/staging.

## Remaining implementation sequence

| Task | Scope | Concepts |
| --- | --- | --- |
| 1 | Foundation and public read routes | App Router, RSC, SSR, TypeScript, Tailwind, typed server fetch, error boundaries |
| 2 | Shared API contracts and session boundary | Shared frontend DTO package, server-only public/private clients, BFF route handlers, CSRF and cookie forwarding, Sanctum |
| 3 | Native authentication | Login, signup, OAuth callbacks, password reset, MFA, session renewal, protected route groups, authorization in Laravel |
| 4 | Public SEO and internationalization | generateMetadata from shared Laravel SEO API, canonical origin selection, JSON-LD, sitemaps, locale routing, hreflang |
| 5 | Public interactive workflows | Client components, RHF/Zod, TanStack Query, save/apply/file upload, server action tradeoffs |
| 6 | Candidate dashboard | Profile, resumes, application/interview history, saved search, notifications |
| 7 | Recruiter and admin dashboards | Tenant-safe ATS, CRUD, bulk writes, moderation, Redux Toolkit for appropriate cross-screen state |
| 8 | Realtime and payments | Reverb, secure private channels, reconnect, checkout, provider callbacks, idempotency and status |
| 9 | Rendering and performance | Safe public-only caching, ISR/revalidation strategy, streaming and Suspense, accessibility, CWV, cache isolation |
| 10 | Verification and deployment | Live Laravel and Playwright E2E, independent image and CI/CD, staging smoke, canonical cutover and rollback |

Do not cache authenticated or tenant-specific data in shared Next caches.
Introduce ISR only with a well-defined invalidation/expiry policy, and verify
all payment/authorization rules remain enforced by Laravel. Keep React,
Next and Blade deployable independently; only one frontend should serve as
the canonical indexable public website.

Official docs:
- https://nextjs.org/docs/app/getting-started/installation
- https://nextjs.org/docs/app/getting-started/server-and-client-components
- https://nextjs.org/docs/app/guides/backend-for-frontend

## Tasks 2–10 — consolidated implementation

This patch assumes Task 1 was applied first. The public main branch at the time
of implementation was still c1eecbb (React SEO). The previously generated React
exit patch was not merged; it is not a prerequisite for these Next routes.
No Laravel business actions, financial calculation, webhook verification, tenant
policies or database models have been duplicated or modified.

### Run

```sh
# Laravel repository .env (example local configuration):
# APP_URL=http://localhost:8000
# SPA_FRONTEND_URL=http://localhost:3000
# SANCTUM_STATEFUL_DOMAINS=localhost:3000,localhost:5173,localhost:8000
# SESSION_COOKIE=laravel-session
# SESSION_SECURE_COOKIE=false
# SESSION_SAME_SITE=lax
php artisan config:clear
php artisan serve --host=localhost --port=8000
# separate terminal
cd frontend/next
cp .env.example .env.local
npm ci
npm run dev
```

Do not mix localhost and 127.0.0.1 for browser origins. Cookies are scoped by
host, not port; local Blade, React and Next can therefore share a Laravel session.
Set LARAVEL_SESSION_COOKIE to the actual Laravel session cookie name.

### Workflow coverage

| Task | Implementation |
|---|---|
| 2 | Shared neutral DTO sources in frontend/shared with checked-in snapshots for independent Docker build contexts. Run node frontend/shared/sync-contracts.mjs after editing canonical schemas. Next direct anonymous reads plus explicit same-origin BFF allowlist, no PAT forwarding, session/XSRF cookie filtering, bounded bodies, upstream JSON and authorized PDF responses. |
| 3 | Native Next routes for login/register, social provider login/signup, reset/forgot password, verification, MFA challenge; server layouts check current Laravel roles; browser role boundary and per-provider Redux/Query state. Logout reload intentionally invalidates the prior in-memory UI. |
| 4 | Public metadata, canonical links, conditional JobPosting JSON-LD (only when reliable data exists), sitemap of first 750 jobs and their companies, English/Hindi listing routes and hreflang, existing Hindi workflow translations. Indexing is disabled by default. |
| 5 | Direct Next job detail save/apply, RHF and Zod, multipart CV upload or saved resume, TanStack Query mutation invalidation. A server action in the application guide validates and redirects a job search; CRUD deliberately uses the BFF so Laravel's CSRF/session protocol remains intact. |
| 6 | Candidate profile, private resume list/upload/download, saved jobs/searches, recommendations, application history/withdrawal, interview and notification screens. |
| 7 | Recruiter companies, job management lifecycle, applications/ATS bulk selection, reviews and interviews, memberships/invitations; admin moderation and audit screens. Redux stores only local company/selection state; all backend actions use the existing authorized API. |
| 8 | Promotion quote/checkout and payment status/reconcile, password confirmation, persistent request key across uncertain checkout retries; Reverb private application/company channel auth and query invalidation. |
| 9 | Public job/companies use uncached SSR/RSC to enforce immediate removal of expired/moderated jobs. Suspense streams job results; only the non-sensitive career guide demonstrates timed ISR. React cache deduplicates detail fetches within a render. Private API responses and session fetches are no-store. |
| 10 | Independent build, CI including contract parity and mock-upstream HTTP smoke, security headers, allowlist tests, deployment Compose, health check and staging gate below. |

Workflow UI is a Next-specific port of the existing React screens: pages and role
layouts are actual App Router routes (not an embedded React Router SPA).
Interactive browser-dependent components are lazy client islands. Do not import
framework-specific browser code into RSC or treat a UI role check as authority.

### Social authentication, email, payments and realtime

The existing Laravel SPA_FRONTEND_URL is a single configured callback
destination. For this Next phase point it at Next. Blade remains independent;
React can still be run, but OAuth, email and payment return destinations are
Next while that setting is selected. Supporting simultaneous independent SPA
callback destinations needs a separate backend feature (trusted origin selection
stored in the initiating session/order, not arbitrary redirect parameters).

Production: configure APP_URL as Laravel's externally reachable HTTPS URL
used for signed emails and OAuth callbacks. If Laravel and Next are on distinct
trusted sibling subdomains, configure SESSION_DOMAIN for that dedicated trusted
parent, SESSION_SECURE_COOKIE=true and SESSION_SAME_SITE=lax so Laravel callbacks
can access the same session. Never share cookies with untrusted subdomains.
Confirm provider callbacks are registered at the Laravel URL. Next does not
proxy arbitrary callback or webhook paths. LARAVEL_API_ORIGIN must match Laravel APP_URL (including HTTPS in production).
Laravel trustHosts restricts request hosts, and signed email/callback URLs depend
on the actual HTTPS scheme. Route that canonical hostname through your TLS edge
or split-horizon internal DNS; do not send an arbitrary internal Docker hostname
or spoof Host/X-Forwarded-Proto. SANCTUM_STATEFUL_DOMAINS
must include the public Next host. Keep Laravel debug disabled and run the
queue workers, scheduler, Reverb, email transport and payment webhook handlers
as in the backend deployment instructions. The edge must terminate TLS,
forward correct Host/Origin, prevent spoofed forwarding headers and enforce
request size/rate limits. The BFF does not relay raw X-Forwarded-For; Laravel
may rate limit the proxy IP collectively, so validate limits under staging load.

Configure NEXT_PUBLIC_REVERB_APP_KEY, NEXT_PUBLIC_REVERB_HOST,
NEXT_PUBLIC_REVERB_PORT and NEXT_PUBLIC_REVERB_SCHEME at build time. Use
public WSS in production, Laravel's Reverb allowed origins and working private
channel authentication. Never expose REVERB_APP_SECRET.

Payment provider amount, currency, order authorization and final status
remain Laravel-controlled. Redirect/QR is only rendered when it is HTTPS;
Next never treats a provider return URL as proof of payment.

### SEO and cache policy

Set NEXT_CANONICAL_PUBLIC=1 and the exact HTTPS NEXT_APP_ORIGIN at both build
and runtime only after selecting Next as canonical and disabling duplicate
public indexing elsewhere. The default is noindex. Keep staging behind
access controls; SEO directives do not secure it. Filtered listing variants
are noindex; public detail pages retain true Laravel 404 status. Hindi
listing UI is localized, but employer-authored descriptions and titles remain
as supplied, and not every provider/server validation message is translated.
The sitemap deliberately caps backend page reads; add segmented sitemaps for
larger catalogues. Remote job structured data is omitted until geographic
eligibility can be represented reliably.

Do not activate ISR on live jobs or private responses until the backend has
a reliable signed event-driven invalidation mechanism and the business accepts
the visibility delay; no generic cache purging endpoint is exposed.

### Deployment

```sh
cd frontend/next
docker build -t jobportal-next:staging \
  --build-arg NEXT_APP_ORIGIN=https://next-staging.example.com \
  --build-arg NEXT_CANONICAL_PUBLIC=0 .
NEXT_IMAGE=jobportal-next:staging \
NEXT_APP_ORIGIN=https://next-staging.example.com \
LARAVEL_API_ORIGIN=https://laravel.example.com LARAVEL_NETWORK=jobportal_backend \
docker compose -f compose.staging.yml up -d
```

Use immutable image digests for real deployments. The health endpoint checks
Next process availability only; separately monitor Laravel readiness and
public API latency. Reverb public build args must be supplied when enabled.
The CI does not deploy or publish images automatically.

### Verification and release gate

```sh
node frontend/shared/sync-contracts.mjs --check
cd frontend/next
npm run check
npx playwright install chromium
npm run test:browser
```

The automated smoke test launches the standalone Next server with a fake upstream
and validates rendered public results, raw status codes, anonymous credential
isolation, BFF cookies and origin filtering, role redirects and private cache
headers. This is not live integration or security certification.

Before switching canonical traffic or claiming production readiness, exercise
the following against a real Laravel staging database and HTTPS deployment:

- Guest, candidate, recruiter and admin; register/verify/reset/logout; social
  login/signup callback, MFA recovery, expired session, password confirmation.
- CSRF cookie renewal, cross-origin and missing-token requests; two tenants;
  role revocation, CV authorization, malformed uploads and 2 MB limits.
- Save/apply repeated submits and duplicate applications; candidate and ATS
  workflows, membership restrictions, status transitions and moderation.
- Stripe/PayPal/Razorpay/UPI configured sandbox checkout; duplicate request key,
  webhook replay, cancel/complete/reconcile, failed amounts and tenant access.
- Reverb private channels, reconnect/disconnect, unauthorized subscriptions.
- Canonical URLs and sitemap with real records, deleted/expired jobs, HTML
  escaping, filtered and Hindi routes; mobile/keyboard/accessibility checks.
- Run existing PHP and React test suites, Docker build, perform browser E2E
  checks and monitor rate limits, latency, logs and resource use.
