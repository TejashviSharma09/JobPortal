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
