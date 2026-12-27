# JobPortal v1 — API reference (Task 3, selective scope)

This is the current manual reference. It supersedes the Task 1 endpoint inventory; the earlier Task 1 and 2A–2C documents contain implementation details. No OpenAPI, Swagger UI, Postman collection or contract testing is introduced in this task.

## Conventions

- Base URL: your canonical HTTPS APP_URL, e.g. http://localhost:8000 for local development.
- Business endpoints are versioned under /api/v1. Send Accept: application/json and Content-Type: application/json for JSON requests. HEAD is supported for GET routes.
- Public endpoints require no auth. Private ones never accept a user/company identifier as proof of authority.
- Business API successes return a JSON object containing data; paginated results include meta and, for the public list only, navigation links. Error responses are JSON, including when Accept is absent. OAuth protocol routes and Blade forms have different response contracts.
- IDs are positive integers, dates are ISO-8601 UTC, structured salary decimals are strings, and absent values may be null. Render job descriptions as text or sanitize before using HTML.
- Private responses and errors are non-cacheable. Respect Retry-After on rate limits. v1 field shapes and enum values are stable; make breaking changes in a future version.

## Endpoint inventory

| Method | Path | Authentication / ability or scope | Success |
|---|---|---|---|
| GET | /api/v1/jobs | Public | 200, public job page |
| GET | /api/v1/jobs/{job} | Public | 200, public job detail |
| GET | /api/v1/me | Sanctum session or profile:read personal token | 200, current profile |
| GET | /api/v1/me/saved-jobs | Sanctum session or saved-jobs:read personal token | 200, current user's public saved jobs |
| POST | /api/v1/me/saved-jobs | Sanctum stateful session only, CSRF, Idempotency-Key | 200, bookmark |
| POST | /api/v1/session/check | Sanctum stateful session only, CSRF | 200, session check |
| GET | /api/v1/partner/companies/{company}/jobs | Passport user JWT, partner:jobs:read, active recruiting membership | 200, authorized company jobs |
| GET | /api/v1/partner/status | Passport machine JWT, partner:status | 200, integration status |

Passport routes are disabled by default until configured. No user-delegated or machine token is interchangeable with a Sanctum personal token.

## Authentication

### First-party session (Sanctum)

Use the application's existing web login, email verification and MFA workflow; it is not a JSON login API. GET /sanctum/csrf-cookie initializes the XSRF cookie and returns 204. Submit the existing POST /auth form with email, password and optional remember, plus CSRF; follow the 302 redirect. If prompted, complete POST /two-factor-challenge with code and CSRF. Password-only success for an MFA user does not establish an authenticated session. DELETE /logout logs out via the web session.

For requests from a same-origin SPA, keep cookies and send Accept: application/json. For mutations, send X-XSRF-TOKEN (URL-decoded XSRF-TOKEN cookie) or a valid X-CSRF-TOKEN header. Cross-origin first-party apps must be on the same site with configured SANCTUM_STATEFUL_DOMAINS, SPA_ALLOWED_ORIGINS and appropriate session cookie domain/security flags. Do not use wildcard credentialed origins.

```js
await fetch('/sanctum/csrf-cookie', {credentials: 'same-origin'});
const xsrf = decodeURIComponent(document.cookie.split('; ')
  .find(x => x.startsWith('XSRF-TOKEN=')).slice('XSRF-TOKEN='.length));
const headers = {Accept: 'application/json', 'X-XSRF-TOKEN': xsrf};
await fetch('/api/v1/me', {credentials: 'same-origin', headers});
await fetch('/api/v1/session/check', {method: 'POST', credentials: 'same-origin', headers});
```

### Sanctum personal access tokens

From Security → Account integrations, confirm your password and create a named token with profile:read and/or saved-jobs:read and validity 1–30 days. The raw token is shown once. Send Authorization: Bearer PERSONAL_TOKEN. These tokens are read-only; the session check and bookmark write reject bearer-only clients. Delete a grant using the account integrations page.

```sh
curl -i "$APP_URL/api/v1/me" \
  -H "Accept: application/json" -H "Authorization: Bearer $PERSONAL_TOKEN"
```

### OAuth2 Passport partner integration

See Task 2B for key and client provisioning. Set PARTNER_OAUTH_ENABLED=true only after setup. OAuth protocol routes:

| Method | Path | Input / response |
|---|---|---|
| GET | /oauth/authorize | Browser, verified session, recent password; client_id, response_type=code, registered redirect_uri, state, scope=partner:jobs:read, code_challenge, code_challenge_method=S256; renders consent |
| POST | /oauth/authorize | Existing consent session + auth_token + CSRF; redirects to registered callback with code and state |
| DELETE | /oauth/authorize | Existing consent session + auth_token + CSRF; consent denial redirects to callback |
| POST | /oauth/token | Form-urlencoded grant parameters; 200 JSON access token or OAuth error |

The third-party client generates unpredictable state and verifier, validates callback state, and exchanges a short-lived single-use code. For authorization_code submit client_id, code, redirect_uri and code_verifier, plus client authentication for confidential clients. For refresh_token submit client_id, refresh_token and client authentication if applicable; securely replace old tokens. User access tokens live 15 minutes; refresh tokens seven days. For client_credentials submit client_id, client_secret and scope=partner:status; machine JWTs live 10 minutes and have no refresh token.

```sh
curl -X POST "$APP_URL/oauth/token" \
  --data-urlencode 'grant_type=client_credentials' \
  --data-urlencode "client_id=$CLIENT_ID" \
  --data-urlencode "client_secret=$CLIENT_SECRET" \
  --data-urlencode 'scope=partner:status'
```

Illustrative successful machine token response (real token omitted):

```json
{"token_type":"Bearer","expires_in":600,"access_token":"REDACTED"}
```

User grants also return refresh_token. Send the returned access token as Authorization: Bearer ACCESS_TOKEN to the appropriate /api/v1/partner endpoint. Revocation, scopes, token expiry, active client and live user/tenant access are checked. Invalid grants/clients/scopes return OAuth protocol errors (e.g. {"error":"invalid_scope"}), not the business error envelope. Consent is an interactive web flow, and validation may use browser redirects.

### Socialite

Google, GitHub, Facebook, LinkedIn and X use browser OAuth redirects with state. POST /social/{provider}/login or /signup starts the flow with CSRF; GET /social/{provider}/callback validates the state and provider. Signup requires same-browser email proof and local password before creating the account. Linked sign-in still enforces MFA. These are not bearer-token issuance endpoints; see Task 2C for link/unlink and configuration.

## Public job list and detail

Request example:

```sh
curl -i "$APP_URL/api/v1/jobs?search=Laravel&work_arrangement=remote&per_page=5&sort=newest"
curl -i "$APP_URL/api/v1/jobs/123"
```

All filters are optional query parameters:

| Field | Validation / behavior |
|---|---|
| search | text, max 200 |
| category | IT, Finance, Sales, Marketing |
| experience | entry, intermediate, senior |
| location_id / location | existing positive ID / text max 100 |
| work_arrangement | onsite, hybrid, remote |
| employment_type | full_time, part_time, contract, internship |
| skill_name | text max 100 |
| skills[] | up to 10 distinct existing positive IDs, AND semantics |
| min_salary / max_salary | integer 0–4294967295; cannot mix with structured filters; max >= min |
| salary_from / salary_to | decimals with 0–2 decimal places, 0–999999999999.99; to >= from; range overlap |
| currency / salary_period | 3-letter currency and hourly/monthly/annually; required for structured range, no FX conversion |
| page | integer 1–2147483647, default 1 |
| per_page | integer 1–50, default 15 |
| sort | newest (default), oldest, title |

Unknown query fields are ignored. Pagination is deterministic offset-based, not a stable snapshot of a changing catalogue. Missing, draft, expired, closed, moderated or archived jobs are not publicly visible.

Sample detail response:

```json
{
  "data": {
    "id": 123,
    "title": "Laravel Developer",
    "company": {"id": 8, "name": "Example Company"},
    "category": {"id": 1, "name": "IT"},
    "location": {"id": 6, "city": "Jaipur", "region": "Rajasthan", "country_code": "IN", "legacy_label": null},
    "experience": "intermediate",
    "employment_type": "full_time",
    "work_arrangement": "remote",
    "salary": {"min": "50000.00", "max": "80000.00", "currency": "INR", "period": "monthly", "legacy_amount": null},
    "published_at": "2026-12-27T09:00:00.000000Z",
    "expires_at": null,
    "links": {"self": "https://jobportal.example/api/v1/jobs/123"},
    "description": "Develop recruitment workflows.",
    "skills": [{"id": 1, "name": "Laravel"}]
  }
}
```

The list uses the same fields except description/skills, with data as an array, links.first/last/prev/next, and meta.current_page/from/last_page/links/path/per_page/to/total. Null links indicate no previous/next page. Legacy salary has unspecified units/period; see Task 1.

## Account and bookmark responses

GET /api/v1/me:

```json
{"data":{"id":15,"name":"Example Candidate","email":"candidate@example.test","verified":true}}
```

GET /api/v1/me/saved-jobs?page=1 (fixed page size 15; unreadable/private jobs omitted):

```json
{"data":[{"id":123,"title":"Laravel Developer"}],"meta":{"current_page":1,"last_page":1,"total":1}}
```

POST /api/v1/me/saved-jobs (verified stateful session, not a bearer-only client):

```js
const key = crypto.randomUUID();
await fetch('/api/v1/me/saved-jobs', {
  method: 'POST', credentials: 'same-origin',
  headers: {...headers, 'Content-Type': 'application/json', 'Idempotency-Key': key},
  body: JSON.stringify({job_id: 123})
});
```

```json
{"data":{"job_id":123,"saved":true}}
```

job_id is a positive integer, Idempotency-Key is a random 16–128 character key containing only letters, digits, dot, underscore, tilde or hyphen. A successful repeated request returns the same response with Idempotency-Replayed: true within 24 hours; first execution returns false. Different valid job ID for the same key returns 409. Job visibility is rechecked before replay. Keys are scoped by account and operation; send a new key for a new operation.

POST /api/v1/session/check (no body; verified stateful session and CSRF):

```json
{"data":{"authenticated":true}}
```

## Partner responses

GET /api/v1/partner/companies/8/jobs?page=1 (fixed page size 15). Results include tenant-resolved, non-soft-deleted jobs, including draft/closed statuses where authorized. The company comes from the path and is checked against current recruitment access; platform privilege alone is not sufficient.

```json
{"data":[{"id":123,"title":"Laravel Developer","status":"draft"}],"meta":{"current_page":1,"last_page":1,"total":1}}
```

GET /api/v1/partner/status (machine grant only):

```json
{"data":{"integration":"recruitment-partner","status":"available"}}
```

## Business API errors

```json
{"error":{"code":"validation_failed","message":"The given data was invalid.","details":{"per_page":["The per page field must not be greater than 50."]}}}
```

```json
{"error":{"code":"forbidden","message":"Forbidden","details":{}}}
```

| Status | Code | Meaning |
|---|---|---|
| 400 | bad_request | Malformed request |
| 401 | unauthenticated | Missing, expired, revoked or invalid credentials |
| 403 | forbidden | Incorrect scope, credential type or membership |
| 404 | not_found | Missing/hidden resource, unknown route/version or disabled partner API |
| 405 | method_not_allowed | Wrong HTTP verb |
| 409 | conflict | Conflicting idempotency key |
| 419 | csrf_token_mismatch | Missing/invalid CSRF token |
| 422 | validation_failed / unprocessable_entity | Invalid input |
| 429 | too_many_requests | Rate limit; respect Retry-After |
| 500 | server_error | Unexpected failure, no stack trace |

Non-validation error details are an empty object. Protocol headers such as Allow, Retry-After and WWW-Authenticate are retained when present. Public jobs: 60/minute/IP across both endpoints. Private API: 60/minute/account plus 120/minute/IP; bookmark writes also 20/minute/account plus 60/minute/IP. Partner routes: 30/minute/IP. Trust only configured reverse proxies.

## Verification

```sh
php artisan route:list --path=api/v1
php artisan route:list --path=oauth
php artisan test
```

The existing feature tests remain the regression suite. Formal contract testing, machine-readable OpenAPI, Swagger and Postman are deferred.

## Task 6–8 additions

See [search, webhooks and recruitment integrations](phase-8-tasks-6-8-search-webhooks-calendar.md)
for the bounded v1 job search endpoint, signed partner webhook protocol,
Google Calendar OAuth and deployment/recovery commands.

## Payment webhooks and application AJAX
See [Phase 8 completion](phase-8-final-payments-discovery.md) for provider-signed
payment webhook paths, AJAX application fragments, reconciliation and setup.
