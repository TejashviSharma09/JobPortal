# Phase 8 — Task 2B: Sanctum, Passport and Socialite

## Architecture and threat model

| Client | Authentication | Access |
|---|---|---|
| Blade / first-party SPA | Existing web guard, session cookie, CSRF, Sanctum stateful API | Current verified account; existing MFA/session epoch |
| Personal CLI/client | Sanctum hashed personal access token | Explicit read abilities, max 30 days, per-user revocation |
| External recruiting partner | Passport authorization code + S256 PKCE | Explicit consent, read-only jobs in companies the user can currently recruit for |
| Partner machine | Passport client-credentials JWT | Integration availability only; no user or tenant access |
| Google/GitHub social sign-in | Socialite stateful OAuth callback | Existing explicitly linked account, followed by local MFA if enabled |

Fortify remains unnecessary: Task 2A already owns login, session integrity, recent password confirmation and TOTP. Do not combine Passport's and Sanctum's HasApiTokens traits on User. Passport's isolated routes use its authorization server and JWT resource server directly instead of a second competing user guard.

## Install and verify

```sh
composer install
php artisan migrate
php artisan optimize:clear
php artisan route:list --path=api/v1
php artisan route:list --path=oauth
php artisan test --filter=ExternalAuthenticationTest
```

### Sanctum SPA and personal tokens

Sign in normally, verify your email, visit **Security → Account integrations → Test first-party API**. The page initializes the CSRF cookie and sends credentialed GET /api/v1/me and POST /api/v1/session/check. For a separate trusted SPA hosted on the same site, set explicit SANCTUM_STATEFUL_DOMAINS (hosts with ports, no scheme), SPA_ALLOWED_ORIGINS (exact origins with scheme), appropriate SESSION_DOMAIN for shared subdomains, secure cookies in production and HTTPS. Never set a wildcard origin for credentials. First initialize /sanctum/csrf-cookie and send X-XSRF-TOKEN (URL-decoded cookie) with credentialed mutations. The built-in login/2FA forms remain the interactive login workflow.

Create a token on Account integrations after password confirmation. Copy the token once; no raw token is stored. Up to ten currently valid tokens may be created, with 1–30-day expiry. The allowlist is profile:read and saved-jobs:read; no wildcard. API tokens cannot access the account management forms or session-only POST.

```sh
curl -H "Accept: application/json" -H "Authorization: Bearer $PERSONAL_TOKEN" "$APP_URL/api/v1/me"
curl -H "Accept: application/json" -H "Authorization: Bearer $PERSONAL_TOKEN" "$APP_URL/api/v1/me/saved-jobs"
```

The API rejects expired/revoked tokens and stale auth versions. Account-wide session revocation, password changes/reset, MFA changes and social linking/unlinking also invalidate personal and user-delegated partner tokens. Machine credentials are not tied to a user.

### Passport — isolated educational recruiting integration

Disabled by default. Generate RSA keys once on the application host and protect them (never commit, share or rotate without planning invalidation). Alternatively provision PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY secrets.

```sh
php artisan passport:keys
php artisan passport:client --public --name="Recruitment partner demo"
# Enter an exact registered HTTPS redirect URL owned by the partner.
php artisan passport:client --client --name="Partner health monitor"
```

Set PARTNER_OAUTH_ENABLED=true only after configuring keys and registering a trusted partner. Clear/rebuild config cache. All other Passport package routes are disabled. Password grant, implicit grant and Passport personal tokens are not offered. The public client uses S256 PKCE and unpredictable state; never expose a confidential client secret to a browser.

Partner auth-code flow:

1. Generate a fresh high-entropy verifier and SHA-256 base64url challenge plus random state.
2. Navigate to /oauth/authorize with response_type=code, client_id, exact redirect_uri, scope=partner:jobs:read, state, code_challenge and code_challenge_method=S256.
3. User authenticates through the web flow, confirms their password and approves the displayed scope. Partner validates returned state against its own original state. Denial must not yield a token.
4. POST form-urlencoded to /oauth/token with grant_type=authorization_code, client_id, code, redirect_uri and code_verifier. Confidential clients also authenticate with their registered secret.
5. Access GET /api/v1/partner/companies/{company}/jobs using Authorization: Bearer ACCESS_TOKEN; active membership and policies are checked on every call. Access token lifetime is 15 minutes.
6. Exchange a refresh token with grant_type=refresh_token, client_id and refresh_token. Store the replacement securely; old refresh/access tokens cannot be reused. Refresh tokens expire after seven days. Revoke a partner grant from Account integrations.

Machine example (10-minute access token, no refresh):

```sh
curl -X POST "$APP_URL/oauth/token" \
  --data-urlencode "grant_type=client_credentials" \
  --data-urlencode "client_id=$CLIENT_ID" \
  --data-urlencode "client_secret=$CLIENT_SECRET" \
  --data-urlencode "scope=partner:status"
curl -H "Authorization: Bearer $ACCESS_TOKEN" "$APP_URL/api/v1/partner/status"
```

The resource server verifies signed JWTs and time claims; the application checks database token expiry/revocation, active client, scopes, token subject/type and live tenant membership. OAuth protocol endpoints keep OAuth error formats; business endpoints use the Phase 8 API error format. Consent/issuance/refresh and account revocation coordinate on the user row lock. This is a learning integration, not a public partner onboarding or OAuth-as-a-service product.

### Socialite Google and GitHub

Register OAuth web applications separately; exact callbacks are APP_URL/social/google/callback and APP_URL/social/github/callback. Set GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI and corresponding GITHUB_* variables. Use HTTPS in production; do not commit secrets.

In Account integrations, confirm local password and link a provider. Return via the stateful callback; the account stores the provider and a hash of its stable subject, not access/refresh tokens or provider email. Sign out and sign in with the linked provider. The local account must be verified; MFA is still required if enabled. An unknown provider identity cannot sign up or link through matching email, even if the provider claims it is verified. Duplicate provider/subject and second identity for the same provider are rejected. Unlink explicitly before changing a linked identity. Existing local password remains available.

OAuth 2.0 delegates access; OIDC adds a standardized identity layer (ID token, issuer/audience/nonce validation, discovery). This Socialite example uses the authenticated provider userinfo API, not an OIDC ID-token assertion. JobPortal's local identity is authoritative. Provider calls are mocked in the tests; live integration requires your registered credentials.

## Operational notes

Do not log authorization headers, authorization codes, verifier values, secrets or refresh tokens. Keep Debugbar disabled in production. Restrict registered partner redirects and client creation to trusted administrators. Schedule `sanctum:prune-expired --hours=24` and `passport:purge` under the existing scheduler/retention policy as appropriate; do not purge active grants. Task 2C / Task 2 security follow-up covers broader negative regressions, idempotency, and API security checks. OpenAPI/Postman coverage follows in Task 3.
