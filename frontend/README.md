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
