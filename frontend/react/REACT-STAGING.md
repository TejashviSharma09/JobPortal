# React workflow completion and staging

Base: main f3ae4f98e399a8f5d8218fac914e74eaf0d2f3fb.

## Contract

Laravel routes under /api/v1/spa and /spa-auth use the existing Sanctum session,
FormRequests, Gates, transactional actions, throttles and signed callbacks.
The new React workflow pages use typed Zod read contracts, React Query
invalidation, Redux selection and native forms. Blade routes and Next.js
compatibility are retained. OAuth consent and hosted payment providers are
necessarily external; return routes use a server-configured trusted React
origin rather than caller-supplied URLs. Signed verification/reset links still
terminate in Laravel first. Same-browser SPA-initiated reset and verification
return to React; cross-device or Blade-initiated links retain Blade behavior.

This release adds native job create/edit/archive/restore/duplicate/review,
one-job bounded bulk ATS triage, applicant notes/evaluation and interviews,
company profile/members/invitations, candidate skills/history/resume download,
application history, saved searches/recommendations, invitation inbox,
platform moderation/audit, provider login/signup, password reset/resend,
password confirmation and promotion quote/status/reconcile.

Limits: no native account security enrollment/social linking, Google reviews,
calendar provider synchronization, platform payment defaults, CV preview,
job report submission, recruiter candidate-discovery or full search filter
editor added here. These existing Laravel features remain usable via Blade.
Read lists are bounded/paginated, notes display the latest 20. English/Hindi
UI labels and persisted locale are supplied, but dynamic backend strings,
validation detail, user-generated content and all possible locale edge cases
are not exhaustively translated. Full accessibility and browser QA remain.

## Configure staging

Use a dedicated HTTPS hostname, trusted edge proxy and an existing Phase 10A
Laravel HTTP service (NOT PHP-FPM). Set Laravel SPA_FRONTEND_URL to the exact
React origin, APP_URL to the canonical Blade/API origin, and configure
SANCTUM_STATEFUL_DOMAINS, SPA_ALLOWED_ORIGINS, SESSION_DOMAIN and
SESSION_SECURE_COOKIE appropriately. OAuth callbacks remain at Laravel's
canonical configured URLs. Cross-subdomain sharing requires trusted sibling
hosts and session cookies with the appropriate parent domain. Verify the
cookie/SameSite policy with the actual providers. Never expose provider
secrets or the Reverb secret in VITE variables.

Create a host-only env file, e.g. /etc/jobportal/react-staging.env:

    LARAVEL_NETWORK=your-existing-staging-network
    LARAVEL_UPSTREAM=http://your-laravel-http-service:80
    LARAVEL_HOST=your-canonical-laravel-host
    REACT_BIND_PORT=5173

Keep the React listener bound to loopback and configure the TLS edge reverse
proxy. The external Reverb endpoint must be reachable over wss:443 with the
React origin explicitly allowed, as in Phase 10A. Do not expose the staging
runner to untrusted workflows; the self-hosted runner must be dedicated to
this repository and labeled jobportal-staging. Protect the staging GitHub
environment with approval and main-only deployment rules.

GitHub staging environment variables:

- STAGING_REACT_URL, STAGING_LARAVEL_URL
- STAGING_REVERB_APP_KEY (public), STAGING_REVERB_HOST
- REACT_STAGING_ENV_FILE (absolute path on staging host)
- STAGING_OWN_COMPANY_ID, STAGING_FOREIGN_COMPANY_ID, STAGING_PROMOTION_JOB_ID
- STAGING_PAYMENT_ORDER_ID (optional pre-existing sandbox order)

GitHub staging environment secrets: STAGING_RECRUITER_EMAIL and
STAGING_RECRUITER_PASSWORD. Use a synthetic verified recruiter fixture with
company ownership, no MFA, and a published job. Never use real customer accounts.
Configure the four payment providers in test/sandbox mode separately. No charges
are initiated by the smoke test.

Run the new manual React staging release workflow on main. With deploy=false
it publishes a SHA-tagged image only. With deploy=true, it updates the dedicated
React compose service, checks the HTTPS edge and runs the real browser smoke
test. No Laravel release or database migration is performed by this workflow;
deploy the Laravel code first using Phase 10A. On failure redeploy the previous
known-good SHA/digest with the same compose project and env file, and inspect
the Laravel/Reverb logs before retrying. The image tag is commit-specific and
must not be overwritten by operational policy.

## Verify

    php artisan route:list --path=api/v1/spa
    php artisan test --filter=React
    cd frontend/react
    npm ci
    npm run check
    npx playwright install chromium
    npm run test:e2e
    npm run test:staging

The real staging test checks login/logout, CSRF transport, company isolation,
payment password confirmation and quote, optional sandbox order status,
actual private websocket subscription and forbidden channel authorization.
Separate provider sandbox E2E tests for Stripe, PayPal, Razorpay and UPI QR
(including duplicate request, webhook replay, failure and reconciliation)
must be executed against the configured sandbox. OAuth login/signup/MFA and
signed email flows must be verified per configured provider. No production
payment creation/capture is performed by these tests.
