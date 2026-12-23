# Phase 3 / Task 1 — Essential identity baseline

Base main: 204c2e91fe8fe1e8526caaa22b2cdf3b140eddcf.

## Existing features retained

Login uses the web/session guard, valid credentials only, session regeneration,
a combined per-IP and email/IP limiter (30 and 5 per minute), and generic failure
messages. Logout invalidates the session and regenerates the CSRF token; both
DELETE logout endpoints now call the same handler directly. The users migration
already creates email_verified_at, password_reset_tokens and sessions, so no schema
changes or auth packages are necessary. The user model already hashes passwords.

## New behavior

- Registration accepts only name, email and password, rejects duplicate email
  (including the unique-constraint race), and does not create privileged roles,
  company memberships or employer accounts. Passwords require at least 12
  characters and at most 72 bytes for Bcrypt. Candidate profile onboarding is
  Phase 4. The email uniqueness semantics follow the database collation as before.
- Registered event triggers the built-in signed verification notification.
  Verification requires the correct signed-in account and current email hash.
  Resends are limited to 3 per minute; links to 10 requests per minute.
  Email changes require current password, revoke reset tokens for old and new
  addresses, reset verification and send a fresh link outside the row lock.
- Public listings remain public. Login, verification, profile and logout work
  for unverified accounts, but candidate applications, employer creation, employer
  job management and private CV downloads now require verified email. Existing
  unverified accounts must verify; do not bulk mark them verified.
- Laravel password broker handles token hashing, expiry (60 minutes), resend
  cooldown (60 seconds) and token consumption. The reset request returns a
  generic response regardless of user existence or broker throttling; this
  does not guarantee identical end-to-end timing across SMTP and unknown users.
  Separate named route limiters supplement the broker. Password reset changes
  the hashed password and remember token, deletes existing database sessions and
  returns the user to sign-in. The user row lock coordinates resets and profile
  email edits on the current single-DB setup; real MySQL concurrency requires
  testing. The built-in auth.session middleware verifies password hashes for
  authenticated routes. Non-database or separate-store session revocation and
  in-flight requests require additional testing/design in later phases.
- Reset form responses use no-referrer and no-store; password reset token is
  excluded from flashed inputs. No CV data or tenant authorization changes.
- Production session cookies default to Secure; retain HttpOnly, SameSite=Lax,
  host-only domain and CSRF middleware. Trusted hosts use the APP_URL hostname
  outside Laravel's local/testing bypass. Configure the canonical hostname and
  HTTPS correctly at the reverse proxy before enabling production mail delivery.
- Phase 2 stale test fixture migration reference corrected.

## Apply and verify

On a local development branch, with composer dependencies installed and an
isolated test database configured:

```bash
php artisan optimize:clear
php artisan migrate:status
php artisan migrate
php artisan route:list --except-vendor
php artisan test --filter=AuthenticationTest
php artisan test --filter=IdentityBaselineTest
php artisan test --filter=DatabaseIntegrityTest
php artisan test
```

Review all Phase 2 migration audit/backup instructions before migrating an existing
database. Never run RefreshDatabase tests against live data. Run the test suite
with SQLite and a separate disposable MySQL database. Test signed link, expired
token, reset replay, concurrent reset attempts, and out-of-band session revocation
with two independent browser sessions and actual mail capture.

For local mail capture use an SMTP test server such as Mailpit, and configure
APP_URL to the exact browser origin, with the correct scheme and port. Example:

```dotenv
APP_URL=http://localhost:8000
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_FROM_ADDRESS=noreply@example.test
```

The existing log mailer is for development only; it writes sensitive links to
logs. In production use a real mail provider, APP_DEBUG=false, the canonical HTTPS
APP_URL and SESSION_SECURE_COOKIE=true. Do not log password reset URLs or tokens,
including access logs, and do not expose the debug toolbar. Configure trusted proxy
addresses only if behind a proxy. Route guards are not a replacement for policies
or the company cutover in Task 2.

## Verification status

Patch generated against source files verified against the pinned Git tree;
git diff --check and clean-base patch applicability checked. No PHP, Composer or
MySQL runtime was available in this workspace, so no claim of PHP lint,
Laravel tests, email delivery or MySQL concurrency passing is made. Sanctum,
Passport, social login, 2FA, detailed session management, company migration and
RBAC remain deferred.