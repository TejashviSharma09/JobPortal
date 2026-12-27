# Phase 8 Task 2A — Guards, providers and advanced web authentication

## Architecture and Fortify evaluation

The existing `web` session guard and `users` Eloquent provider remain the
single identity path for Blade. Laravel's session guard is responsible for
credential validation, loading and remembering users, authenticated session
creation and logout. The provider looks users up and verifies/rehashes
passwords. The existing `users` password broker issues and validates password
reset tokens; it is not a separate authentication guard.

Fortify is a headless authentication backend with login, registration,
verification, reset, password confirmation and two-factor features. It is
appropriate when adopting a starter kit or replacing the complete auth
pipeline. JobPortal already has bespoke, tested registration, tenant/email
verification, reset-token invalidation, throttling and localization flows.
Registering Fortify's parallel routes could create conflicting paths or a
second login path that bypasses an existing invariant. **Do not install
Fortify for this task.** Reuse Laravel's session guard, password-confirmation
middleware and Eloquent provider. Use `pragmarx/google2fa` for the standard
TOTP algorithm (no home-grown cryptography or external QR service).
`composer.lock` pins the direct and transitive dependencies.

References:
- https://laravel.com/docs/12.x/authentication
- https://laravel.com/docs/12.x/fortify
- https://github.com/antonioribeiro/google2fa

## Request flows

1. `POST /auth` validates credentials via the configured web provider
   without creating an authenticated session. Credential validation uses
   the guard's timebox; the validated identity is rechecked under a user row
   lock against password hash and account version before rehashing.
2. For an ordinary account, Laravel performs full login, rotates the session
   ID and CSRF token, and records the account version. Existing remember-me
   behavior remains supported. The remember token is initialized under the
   user lock if required.
3. For a confirmed MFA account, the request remains a guest. Only the
   user ID, account version and five-minute expiry are stored in the pending
   session; the session ID is rotated. Neither credentials nor codes are
   persisted in the pending marker. No private recruitment, Horizon or
   broadcasting route may be used by this guest.
4. `POST /two-factor-challenge` consumes a current TOTP or one recovery code
   under a database transaction and row lock. The pending version must
   still match and must not be expired. Only then is the user logged in
   and the pending marker cleared. MFA sessions do not issue remember-me
   cookies, and recaller-only authentication for MFA users is rejected.
5. The framework login event is emitted only at full authentication.
   Attempting/Failed events retain the email but never include raw password
   input. A correct password awaiting MFA is not a failed login.

## Account security

Profile → Account security routes require `auth`, `auth.session` and
`password.confirm`. Default confirmation period: 900 seconds. A user can
manage their own security even before email verification; recruitment's
existing `verified` and tenant policies are unchanged.

| Method | Route | Action |
| --- | --- | --- |
| GET/POST | /confirm-password | Confirm the current password (built-in middleware timestamp) |
| GET/POST | /two-factor-challenge | Complete the pending guest challenge |
| GET | /security | Show setup state, recovery-code count and revocation action |
| POST | /security/two-factor | Create an encrypted pending setup key |
| POST | /security/two-factor/confirm | Verify setup TOTP; enable MFA and issue recovery codes |
| POST | /security/two-factor/recovery-codes | Consume a current factor and replace all recovery codes |
| DELETE | /security/two-factor | Consume a current factor and disable MFA |
| DELETE | /security/sessions/others | Revoke other sessions; require a factor when MFA enabled |

Enrollment is opt-in. Add the displayed 32-character secret manually to
a compatible authenticator, as a time-based account (six digits, 30-second
period, SHA-1). Setup expires after ten minutes and is bound to the session
that initiated it using a secret fingerprint. Only successful proof enables
MFA. The key is not displayed after enrollment.

Laravel encrypted casts protect the TOTP secret and recovery-code digest
array. Eight randomly generated 128-bit recovery codes are shown once in a
no-store response. Only SHA-256 digests are persisted; consumption deletes
the matched digest atomically. A TOTP step must be newer than the last
accepted step, including the step used for enrollment, so wait for a fresh
code before using it again. The verifier permits one step of clock skew on
either side. The user row lock serializes OTP and recovery-code consumption
with password resets and other security mutations. Each mutation uses the
authenticated user's ID, not client-supplied identity or role.

Rate limit password confirmation and account-security writes by user/IP;
rate limit the guest challenge by pending account/IP. Use a shared cache
store in a multi-server deployment. Code fields are excluded from validation
old input, and sensitive auth routes disable the optional Debugbar. Recovery
codes and setup responses use no-store/no-referrer headers. Never log
request bodies, secrets or recovery-code responses. Deploy with
`APP_DEBUG=false`, `DEBUGBAR_ENABLED=false`, secure cookies and HTTPS.

## Session revocation

The migration adds `users.auth_version` (default zero). Account security
changes bump the version and rotate remember tokens while holding the user
row lock. Database-backed sessions for that user are deleted; the current
confirmed session is re-established with the new version and a regenerated
ID when appropriate. Middleware checks this version on the entire web
stack, including Horizon and broadcasting authorization, rather than
depending only on physical deletion from a specific session backend.
Pre-migration sessions without a version are compatible only with version
zero non-MFA accounts. Active MFA requires a user-specific second-factor
session marker. A legitimate new non-MFA remember-token login records the
current version. Resetting a password revokes all sessions and pending
login/enrollment proofs without disabling already-confirmed MFA.

Revocation takes effect on the next HTTP request (or subscription
authorization); it cannot undo an in-flight request and does not disconnect
already-connected Reverb sockets. Existing refresh-only socket messages
contain no private data; authorized HTTP is still required to fetch records.
Database session storage is recommended; the version guard provides
revocation even if an old session payload remains in another backend.

## Forward integration constraints

Task 2B must deliberately integrate Sanctum stateful SPA requests with the
same web session integrity and MFA challenge. A social callback or OAuth
authorization must not bypass MFA by calling Auth::login directly. Use the
shared session completion helper only after the required proofs; its default
rejects MFA-user login without an explicit verified-factor result. API
tokens and OAuth refresh/access tokens need their own expiry/revocation and
scope policy. Web session revocation alone does not revoke future tokens.
Do not create competing account stores or modify tenant membership rules.

## Deployment and verification

Keep the existing application encryption key and backups. Do not generate
a replacement key on an existing deployment. Apply the migration before
serving the updated authentication middleware (use a maintenance window
for this schema-dependent change).

```sh
composer install
php artisan migrate
php artisan optimize:clear
php artisan route:list --path=security
php artisan test --filter=AdvancedAuthenticationTest
php artisan test
composer audit --locked
```

Test guests/ordinary login, valid and expired password confirmations,
setup-session binding, encrypted secret storage, serialization, pending login
access denial, TOTP replay, single-use and regenerated recovery codes,
expiry/throttling, stale MFA and normal remember-cookie behavior, password
reset, session invalidation, and existing tenant/authorization/API tests.
Integration tests requiring real Redis/MySQL may skip when infrastructure
is absent; exercise those services before production. The audit found
86 advisories in 14 pre-existing locked packages (12 high); no advisories
were reported for the two newly installed packages. Resolve pre-existing
advisories in a separate dependency remediation update before deployment.
