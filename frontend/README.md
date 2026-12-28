# JobPortal frontend clients

Laravel remains the system of record. Blade stays available, including every existing route, as Phase 10A proceeds.

## Client boundaries

- Blade: existing `resources/views`, root Vite build and Laravel web routes.
- React: `frontend/react`, its own package lock, Vite build and development server.
- Next.js (future): `frontend/next`, independently deployable, sharing the API contract.
- Shared TypeScript contracts, pure helpers and transport interfaces can move to `frontend/shared` when the second TypeScript client arrives. Do not share router-specific components, browser-specific session code or server credentials.

## Switch the presentation layer, not business rules

1. Keep Blade as the default for now. Task 1 uses a clearly labeled, fixture-only React screen; it does not replace /jobs.
2. Each new API endpoint should delegate to the existing authorized Laravel Actions/Services and use the same policies, Form Requests, transactions and visibility scopes as Blade. The versioned /api/v1 contract is the boundary. Use JSON error and pagination contracts; never expose raw Eloquent data.
3. Maintain independent builds and allow concurrent access in development/staging. In deployment, an explicit Nginx routing/upstream choice will serve the selected client (Blade, React SPA or Next.js server); no global environment switch that disables API routes. Initially use separate hosts or an intentionally configured path prefix. Keep /api, /sanctum, auth, OAuth callbacks and webhook routes on Laravel; SPA fallback must never catch them.
4. Prefer a same-origin browser API reverse proxy when configuring deployment; if using sibling subdomains configure exact trusted hosts/origins, cookie scope, Sanctum stateful domains, CSRF and HTTPS. Next.js server-side requests will require deliberate per-request cookie forwarding, not a shared global token or user-data cache. No credentials in VITE_* or NEXT_PUBLIC_* variables.
5. Keep existing Phase 10A Docker context, PHP image, Blade frontend build and Compose configuration unchanged until the separate frontend deployment task. Deploy and rollback each client independently; migrate routes only after parity tests.

## Main audit (Task 1)

- Laravel's routes/api.php exposes GET /api/v1/jobs, /jobs/{job}, /search/jobs and protected /me endpoints.
- bootstrap/app.php enables Sanctum stateful API. config/cors.php currently allows GET, POST, DELETE and OPTIONS; additional API update methods and paths will need a deliberate review in the auth/API tasks.
- Most candidate, recruiter and admin operations are currently in routes/web.php. Implement their API adapters incrementally, not by scraping HTML or cloning business logic.
- Current Laravel Dockerfile builds Blade assets from root package.json; the Docker allowlist excludes frontend/. React does not change this.
- The React lab data is intentionally local until Task 4. Its view model is deliberately not the API DTO.

## Task 1 run

From the repository root:
```sh
cd frontend/react
npm ci
npm run dev
npm test
npm run build
```

Open the local URL printed by Vite (default port 5173 if available). Blade can run separately using the existing commands. This setup has no Laravel migrations or auth changes.

## Follow-up

Task 2: feature architecture, Tailwind/shadcn, linting and testing setup. Task 3: React Router. Task 4: typed API adapter to the existing /api/v1 endpoints. Task 5: cookie auth and policy-aware access. Keep the frontend selection at the deployment boundary; use shared API contract tests for parity.

## Task 2 — React project architecture

The React client now has its own Tailwind v4 Vite plugin, CSS design tokens, shadcn/ui registry components, ESLint, Prettier and component tests.
It preserves the Task 1 demo data and saved-job behavior. Actual API calls, auth and client switching remain later tasks.

Inside `frontend/react/src`:
- `app/` is composition and (later) routing/providers.
- `features/jobs/` owns the listing page, domain view model, sample data, pure filtering, job card and local hook. Other features should follow this pattern.
- `components/ui/` owns transport- and router-agnostic shadcn primitives.
- `components/` owns reusable composite controls; shared components do not import features.
- `lib/` owns framework-neutral helpers and client-only Vite environment access.
- `test/` owns the test setup. Keep feature-specific tests near their feature.

The UI primitives are adapted from the shadcn/ui new-york-v4 registry (see `react/SHADCN-LICENSE.md`). Configuration is in `react/components.json` and design tokens in `react/src/styles.css`. Add future primitives selectively; review resulting diffs and dependency changes. The project uses individual Radix Slot imports for the included components.

From the Laravel repository root:
```sh
npm --prefix frontend/react ci
npm --prefix frontend/react run check
npm --prefix frontend/react run dev
```

The optional `frontend/react/.env.example` documents a public app-name setting. Vite and future Next.js need distinct environment adapters; no API secrets are public configuration. Share pure utilities and API types when the second client exists rather than creating a premature package.

## Task 3 — Routing and layouts

React Router data mode defines route topology in `react/src/app/router/routes.ts` and public path helpers in `paths.ts`. Layouts provide shared navigation and outlets. Job detail uses a lazy loader with strict positive numeric ID validation; route boundaries show safe generic errors or not-found views. Search and arrangement live in the URL, with search typing replacing history and filter choices creating history entries. The job demo state is scoped to the jobs layout, surviving list/detail navigation only.

Route map: / redirects to /jobs; /jobs/:jobId shows fixture details; /login and /register are informational placeholders; /candidate, /recruiter and /admin require a matching verified role and render dashboard placeholders. SessionContext defaults to anonymous until Task 5. Tests inject sessions solely to exercise guards. No demo login, localStorage role, query-based bypass, or actual account data is provided. Client guards only control presentation; future loaders and API requests must independently rely on Laravel auth and authorization. The role vocabulary here is a UI placeholder to be mapped to backend memberships and platform permissions in Task 5, not a new backend RBAC model.

Deploy React at the root of a dedicated host for now. The host must return its React index.html for known SPA navigations and unknown browser paths, but must not route /api, /sanctum, auth/OAuth callbacks, webhooks or static asset failures to the SPA. Do not alter the existing Blade Nginx configuration until the deployment task. Next.js can later use its own routing and layouts while retaining the public paths and Laravel API contract.
