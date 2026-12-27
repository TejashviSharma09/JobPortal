# Phase 8 — Task 2C — API security and social signup

Baseline: main fd0bcce (Task 2B). Existing Blade/session auth, MFA, Sanctum and isolated Passport tokens remain separate.

## Social login and signup

| Provider | Socialite driver | Exact callback relative to APP_URL | Configuration |
|---|---|---|---|
| Google | google | /social/google/callback | GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI |
| GitHub | github | /social/github/callback | GITHUB_CLIENT_ID, GITHUB_CLIENT_SECRET, GITHUB_REDIRECT_URI |
| Facebook | facebook | /social/facebook/callback | FACEBOOK_CLIENT_ID, FACEBOOK_CLIENT_SECRET, FACEBOOK_REDIRECT_URI |
| LinkedIn | linkedin-openid | /social/linkedin/callback | LINKEDIN_CLIENT_ID, LINKEDIN_CLIENT_SECRET, LINKEDIN_REDIRECT_URI |
| X (Twitter) | x | /social/x/callback | X_CLIENT_ID, X_CLIENT_SECRET, X_REDIRECT_URI |

Register these exact HTTPS callbacks with the respective developer dashboards. LinkedIn requires the Sign In with LinkedIn using OpenID Connect product and scopes; X requires an OAuth 2.0 confidential web app with user authentication enabled and the user-read permissions required by the installed Socialite driver. X uses S256 PKCE. Facebook requires Facebook Login configuration and applicable review/Live mode; Google configure consent and OAuth web client; GitHub register OAuth App. Provider policies, consent, permissions and pricing may vary. A provider appears only when its credentials and redirect are configured. No additional Composer package is required.

- Login: linked provider subject only; local email must be verified; existing MFA runs before full login.
- Signup: explicit button on Register, OAuth redirect with state and intent, short-lived verified provider subject in the session, then **local email challenge before any account or social link exists**. Enter your own new email, open signed verification link in the same browser, then provide name and local password. Password is necessary for the existing password-confirmation and recovery workflow. Provider email is never trusted as proof or used to auto-link.
- Email challenge is signed, random, single-use and bound to that browser session. Signup expires in 15 minutes, callback intent in 5 minutes. Sending a fresh email invalidates the previous challenge. Successful signup creates the verified account and link atomically. No user-supplied role, verification flag or membership is accepted.
- Existing email: sign in normally and link through Security → Account integrations after recent password confirmation. Existing provider subjects cannot register a second account.
- No provider access/refresh token or raw provider ID is stored; database stores a hash of the stable subject. Do not alter the OAuth application/client identity without planning a migration for its app-scoped subjects.
- Stateful Socialite callback uses the authenticated userinfo endpoint, not an unvalidated OIDC ID token. X account email may be absent; signup still works. Local email verification prevents enrollment of attacker-controlled providers on an unverified victim email.
- Configure real MAIL_* settings (and a bounded SMTP timeout), secure HTTPS cookies, a server-side session driver, and shared cache locks for the blocked signup routes. Do not log raw mail bodies, signed URLs, OAuth codes or credentials in production.
- Instagram: Meta's current Instagram Login API is for business/creator integrations, not general consumer account sign-in. Do not expose an ordinary Instagram login/signup button or repurpose a professional-account API for candidate identity. Consider separately scoped Instagram professional account integration later only if there is an actual Instagram business-management use case.

Provider references:
- https://laravel.com/docs/12.x/socialite
- https://learn.microsoft.com/en-us/linkedin/consumer/integrations/self-serve/sign-in-with-linkedin-v2
- https://docs.x.com/fundamentals/authentication/oauth-2-0/user-access-token
- https://developers.facebook.com/documentation/business-messaging/instagram-messaging/changelog

## API security

### Idempotent first-party bookmark creation

POST /api/v1/me/saved-jobs

Authentication: verified current Sanctum stateful session, including the existing MFA/session version check. CSRF required. Personal tokens remain read-only; Passport partner grants cannot use first-party endpoints.

Headers: Accept: application/json, Content-Type: application/json, X-XSRF-TOKEN (decoded cookie), Idempotency-Key (random 16–128 characters from A-Z, a-z, 0-9, dot, underscore, tilde, hyphen, without spaces).

JSON: {"job_id": 123}

Example from a trusted first-party SPA after login and GET /sanctum/csrf-cookie:

```js
const key = crypto.randomUUID(); // reuse this exact key for retry of same payload
const xsrf = decodeURIComponent(document.cookie.split('; ').find(x => x.startsWith('XSRF-TOKEN=')).slice('XSRF-TOKEN='.length));
const response = await fetch('/api/v1/me/saved-jobs', {
  method: 'POST', credentials: 'same-origin',
  headers: {
    'Accept': 'application/json', 'Content-Type': 'application/json',
    'X-XSRF-TOKEN': xsrf, 'Idempotency-Key': key
  },
  body: JSON.stringify({job_id: 123})
});
```

- 200 with data.job_id and data.saved, Idempotency-Replayed=false for first execution, true on replay.
- Same key with different valid job ID: 409. Invalid key/payload: 422. Missing auth: 401. Forbidden credential type: 403. Missing/private/expired job: 404, even on replay. CSRF failure: 419. Rate limit: 429.
- Unique key scope = authenticated user + operation + SHA-256 key. Fingerprint covers the normalized validated job ID. User ID is derived only from auth. Account lock coordinates session revocation and duplicate execution; resource lock and DB unique saved-job constraint enforce atomicity. Result ledger commits with mutation, not separately. No failed result recorded.
- 24-hour replay window; scheduler prunes expired ledger rows. After expiration a retry is new execution; bookmark upsert is still naturally idempotent. Replaying an old successful request after removing a bookmark returns the historical result; use a fresh key to save again. No generic cache-based idempotency middleware or payment-specific semantics yet.

### Additional hardening

- Private API account+IP limits and separate mutation account+IP budget (20/account/minute, 60/IP/minute).
- CORS only allowlisted origins; idempotency headers explicitly allowed/exposed. Errors are JSON and non-cacheable.
- Saved job responses explicitly serialize only ID/title. Partner scopes must appear both in verified JWT and active database token, with existing membership check each request.
- Callback state/PKCE verifier cleanup, bounded Socialite HTTP calls, and session locking. No overlapping authentication guards.

## Run

```sh
composer install
php artisan migrate
php artisan optimize:clear
php artisan test --filter='SocialSignupTest|ApiHardeningTest|ExternalAuthenticationTest'
php artisan test
```

Tests use SQLite, actual local mail array transport, real OAuth JWT token exchange with generated RSA keys, real Socialite authorization redirect construction, and mocked provider callbacks. Real provider app review/credentials, SMTP delivery and production MySQL concurrency must still be checked in staging; the test suite does not prove these external behaviors.
