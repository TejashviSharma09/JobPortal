# JobPortal React: tasks 4–18

Tasks 1–3 are already in main. This patch is an incremental API-backed React release, not complete Blade parity.

## Architecture

Laravel remains the only writer and authority for lifecycle, identities, tenants, payments and validation. Both React and future Next.js consume versioned JSON over an HTTP boundary. Blade remains available on its canonical origin. Never port authorization or transactional payment rules into a client. The SPA routes require a verified stateful Sanctum session, reject PATs, and reuse existing FormRequests, policies, services and transactional actions. Public APIs are shared. Browser tokens are not placed in storage.

React uses TanStack Query for remote state, Redux Toolkit for company selection and ATS selection (cleared on tenant switch/logout), Context for the verified session snapshot, Zustand for local presentation preference, and URL parameters for public filters. The API adapter and Zod DTOs have no router dependency; extract them into a shared package when starting Next.js. React Router layouts and browser hooks remain framework-specific. Next.js server rendering requires a separate server-side cookie/CSRF forwarding design; this patch does not add Next.js.

## Task coverage

| Task | Implementation                                                                              | Remaining parity                                                                         |
| ---- | ------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| 4    | Axios client, typed/validated envelopes, pagination, timeouts, cancellation, error mapping  | Full OpenAPI synchronization                                                             |
| 5    | Sanctum cookie session, CSRF, verified roles, login, signup, MFA, logout                    | Social login, reset, verification, account security use Blade                            |
| 6    | Redux Toolkit typed company and ATS selection                                               | Bulk mutation not implemented                                                            |
| 7    | Query cache, invalidation, Context, Zustand                                                 | Full live backend integration tests                                                      |
| 8    | RHF/Zod auth, profile, application; PDF validation and server validation                    | Remaining complex forms and field-level error UI                                         |
| 9    | Real public list/search/filter, job detail, company detail, save, apply                     | Full salary/category filtering, map, Google reviews use Blade                            |
| 10   | Profile, resumes, saved jobs, applications/withdrawal, interview and notification list/read | Detailed history, skills, education, calendar, recommendations, saved searches use Blade |
| 11   | Authorized company selector, counts, job list/submit/close, ATS status transitions          | Create/edit/publish, bulk ATS, notes, interviews, membership management use Blade        |
| 12   | Protected aggregate admin dashboard                                                         | Moderation/audit/payment management use Blade; no new user CRUD                          |
| 13   | Echo/Reverb private refresh events and query invalidation                                   | Live socket/reconnect verification and broader event coverage                            |
| 14   | Confirmed payment history, authorized payment detail and hosted checkout handoff            | Native React checkout/status reconciliation not implemented                              |
| 15   | i18next English/Hindi navigation and public heading                                         | Full translation, locale persistence and localized formatting                            |
| 16   | Route chunks, lazy chart, search debounce, labels, pending states                           | Browser performance and WCAG audit                                                       |
| 17   | Vitest, Redux/contract tests and mocked Playwright public/guard route                       | Live Laravel, role/tenant/mutation/payment/channel tests                                 |
| 18   | Independent Docker image, Nginx SPA and API proxy, GitHub CI/build artifact                 | Configure staging/production edge and deploy; no automatic production rollout            |

## Local

Run Laravel and its dependencies from the repository root using Phase 10A or the existing artisan workflow. In Laravel .env set APP_URL=http://localhost:8000 and SANCTUM_STATEFUL_DOMAINS=localhost:5173,localhost:8000; use HTTP-compatible session settings for development only. Use the same hostname (localhost, not a mixture of localhost and 127.0.0.1). Enable only necessary SPA_ALLOWED_ORIGINS; never use a wildcard with credentials.

From frontend/react:

    cp .env.example .env
    npm ci
    npm run dev
    npm run check
    npx playwright install chromium
    npm run test:e2e

Open http://localhost:5173. For real-time set the public VITE_REVERB_* values to the browser-reachable Reverb endpoint and configure the exact frontend origin on the Laravel Reverb server. Do not expose the Reverb secret. Sign in using a verified seeded account. Test profile, uploads, applications and cross-tenant denial with separate users before deployment.

## Deployment and frontend switching

Keep Laravel Blade at app.example.com and deploy React at react.example.com behind your TLS edge. Build with VITE_BLADE_ORIGIN=https://app.example.com (and the public Reverb args if enabled). A sibling Next.js client may later use next.example.com. Cookie SSO across sibling origins requires mutually trusted subdomains, SESSION_DOMAIN=.example.com, SESSION_SECURE_COOKIE=true, consistent session storage and explicit SANCTUM_STATEFUL_DOMAINS including each deployed host. Do not share cookies with untrusted subdomains. If isolation is preferred, use separate host-only cookies and require sign-in on each origin. Update SPA_ALLOWED_ORIGINS only for explicit allowed cross-origin requests. Do not weaken Laravel's canonical trustHosts or CSRF. Verify login, cookie renewal, secure flags, email links, MFA and logout across the chosen configuration.

    docker build --build-arg VITE_BLADE_ORIGIN=https://app.example.com -t jobportal-react .
    docker run --rm --network YOUR_PHASE10A_NETWORK -p 127.0.0.1:5173:8080 \
      -e LARAVEL_UPSTREAM=http://YOUR_LARAVEL_WEB_SERVICE:80 \
      -e LARAVEL_HOST=app.example.com jobportal-react

The upstream must be the existing Laravel HTTP service, not PHP-FPM. The edge must overwrite X-Forwarded-Proto with https, be the only caller of this Nginx container, and configure the existing Laravel trusted-proxy/TLS policy for that network. The API proxy keeps same-origin browser requests and preserves the canonical Laravel host. Reverb is separately exposed through the existing secure websocket endpoint. Do not route payment webhooks to the SPA. Use SHA-pinned image releases and existing Phase 10A rollback strategy in production. React CI produces a build artifact and validates the image without deploying; wire a separate release workflow after staging configuration is known.

## Verification gate

- Run npm run check and npm run test:e2e.
- Run Laravel php artisan route:list --path=api/v1/spa and php artisan test in the full backend checkout.
- Exercise 401, 403, CSRF rejection, revoked session, bearer-token denial, invalid forms, candidate/CV isolation, cross-company denial, concurrent ATS transitions and payment re-authentication.
- Verify private channel authorization, reconnect and cache refresh with real Reverb.
- Validate Nginx config, actual TLS/cookie settings, SPA deep links and Blade handoffs before declaring production readiness.

The patch was prepared from exact main-branch source files, with frontend checks executed. The execution environment lacked the Laravel runtime and Docker; external Chromium downloads were blocked. CI/live smoke verification is required.
