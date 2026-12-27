# Phase 8 — Tasks 6–8: search, webhooks and recruitment integrations

Dependencies: Laravel Scout and the Meilisearch PHP SDK. These additions preserve
the existing Blade discovery, v1 job catalogue, Sanctum and Passport contracts.
All external integrations are opt-in. Run `composer install`, `php artisan migrate`,
`php artisan config:clear` and restart the existing queue workers/Horizon after deployment.
Enable the existing recruitment scheduler and retain its shared coordination cache.
Use production HTTPS and secret management; do not commit real credentials.

## 6. Scout and full-text search

`GET /api/v1/search/jobs?q=laravel&page=1&per_page=20` is public and rate-limited.
It accepts a 2–200-character query, pages 1–10, page sizes 1–20, returns
`data` of existing public JobResources and `meta` with page, per_page, has_more
and backend. Invalid input returns the existing v1 422 error shape. The result
window is capped at 200 engine suggestions; it is not a cursor or exhaustive
count. Existing `GET /api/v1/jobs` filtering, sorting and pagination are unchanged.

- Default `SCOUT_DRIVER=database`: MySQL/MariaDB migration adds a FULLTEXT
  index on job title and description; Scout issues the full-text query.
  SQLite uses the SQL substring fallback. Tokenization, stopwords, minimum
  token lengths and ranking differ across engines.
- Meilisearch is optional for typo tolerance and relevance. Deploy a compatible
  Meilisearch 1.x server privately (bind locally or restrict network access).
  Use a strong master key when provisioning; configure a separate restricted
  server-side application key permitting the required search, document and
  index/settings operations for the job index. No browser or tenant should
  receive this key or query the engine directly.

```dotenv
SCOUT_DRIVER=meilisearch
SCOUT_PREFIX=jobportal_
MEILISEARCH_HOST=http://127.0.0.1:7700
MEILISEARCH_KEY=replace-with-secret
```

```bash
php artisan config:clear
php artisan scout:sync-index-settings
php artisan search:reindex-public-jobs
php artisan queue:work
curl 'http://localhost:8000/api/v1/search/jobs?q=laravel'
```

Only public job IDs, titles and descriptions are indexed. The external index's
displayed attributes expose IDs only; the app rechecks the live SQL visibility
scope (tenant mapping, lifecycle, moderation, soft deletion and expiry), hydrates
public resource fields from SQL and preserves engine ordering. A stale or
malicious engine cannot return private job content through this endpoint.
Connection/read failures fall back to bounded SQL results. No engine exception
message is sent to callers.

Model save/delete/restore events enqueue ID-only jobs after commit. A shared
per-job mutex serializes index writes, re-reading the committed state rather
than stale serialized models. Out-of-order jobs therefore converge on current
visibility. The SDK submits asynchronous tasks to Meilisearch: API acceptance
does not guarantee immediate indexing or task success. Monitor Meilisearch task
failures and queue failures, and run the daily reconciliation command or manually
reindex after downtime or bulk SQL changes. If a force-delete sync was lost,
stop index workers/writes during maintenance, run
`php artisan scout:flush 'App\Models\Job'`, sync settings, and reindex to clean
orphan documents. Do not use direct import in place of the queued reconciler.
Consider batching and benchmark search/reindex on production-sized data before scaling.

## 7. Durable partner webhooks

One operator-provisioned external recruitment partner/company is supported.
Set these server-side variables (distinct independent random secrets, at least
32 characters each). Company ID is trusted server configuration, never request input.

```dotenv
RECRUITMENT_WEBHOOK_ENABLED=true
RECRUITMENT_WEBHOOK_COMPANY_ID=1
RECRUITMENT_WEBHOOK_URL=https://partner.example/hooks/jobportal
RECRUITMENT_WEBHOOK_OUTGOING_SECRET=replace-with-random-secret
RECRUITMENT_WEBHOOK_INCOMING_SECRET=replace-with-another-random-secret
```

The HTTPS endpoint must be under the operator's control/approval. Restrict
production egress to approved destination IPs/DNS and block private/link-local
networks at the infrastructure layer; this is not a tenant-configurable URL
fetcher. Redirects are disabled. Invalid enabled configuration fails closed
during matching lifecycle transactions; validate it before enabling.
The transactional outbox records job.published, job.closed, job.expired and
job.changed (moderation changes); rollback removes the record. Only the configured
company's job ID, company ID, event type, timestamp and stable event UUID leave the app.
Delivery is at least once, not exactly once. The consumer must deduplicate the
event_id persistently, process transactionally and return 2xx on duplicates.

Headers: X-JobPortal-Event-Id, X-JobPortal-Timestamp (Unix seconds),
X-JobPortal-Signature (`v1=` plus lowercase hex HMAC-SHA256 of
`timestamp + "." + exact raw body`, using the outgoing secret).
Example body:

```json
{"event_id":"5cf4027f-1941-4746-a63c-7e7de9eb6fbc","type":"job.published","occurred_at":"2026-12-27T10:00:00.000Z","data":{"company_id":1,"job_id":42}}
```

Consumer checks timestamp within five minutes, computes HMAC over raw bytes,
uses constant-time comparison and deduplicates before business processing.
To acknowledge a delivery, POST the following independently signed body to
`/api/v1/webhooks/partner` with X-JobPortal-Timestamp and X-JobPortal-Signature,
this time using the separate incoming secret:

```json
{"event_id":"25e91c32-931a-4b9d-beca-3af140020d0d","type":"job.acknowledged","delivery_id":"5cf4027f-1941-4746-a63c-7e7de9eb6fbc"}
```

A new valid receipt returns 200 with `data.accepted=true, data.duplicate=false`.
Exact duplicates return 200 with duplicate=true; reused event UUID with a
different raw body returns 409. Invalid signatures or expired timestamp return
401, missing or foreign delivery 404, invalid schema 422, malformed JSON 400,
oversized body 413 and excess requests 429. No account bearer token or browser
session is needed. An acknowledgement updates only the matching tenant's
delivery audit field, not job or candidate data.

Delivery records persist before attempts, with per-attempt status and bounded
exponential backoff (up to five attempts; 408/429/selected 5xx and connection
failure retry, other non-2xx fail). A two-minute lease protects against duplicate
workers and permits recovery after a crash. A repeated send retains its event ID
but receives a fresh timestamp/signature. Inspect partner_webhook_deliveries and
partner_webhook_attempts as an operator; do not expose raw bodies or credentials
in public logs. Started attempts may remain after worker death.
The receipt table is the durable dedupe ledger; retain it for the partner
contract's lifetime unless an explicit archival policy preserves deduplication.

```bash
php artisan webhooks:dispatch
php artisan webhooks:dispatch --retry=5cf4027f-1941-4746-a63c-7e7de9eb6fbc
```

Retry is explicit for failed deliveries; it preserves the event ID, payload and
destination binding. A changed destination cannot silently receive an old
delivery. Rotate keys in coordination with the partner and reconcile old
delivery rows if deliberately changing endpoints or tenants.

## 8. Recruitment integrations

### Google Calendar (separate delegated authorization)

Enable Google Calendar API in a Google Cloud project, create web OAuth client
credentials, configure the OAuth consent screen/test users and register the
exact callback URI. Use an approved HTTPS redirect in production.

```dotenv
GOOGLE_CALENDAR_ENABLED=true
GOOGLE_CALENDAR_CLIENT_ID=replace-with-client-id
GOOGLE_CALENDAR_CLIENT_SECRET=replace-with-client-secret
GOOGLE_CALENDAR_REDIRECT_URI=https://portal.example/security/calendar/callback
```

Sign in as a verified recruiter and confirm password, then Account security →
Account integrations → Google Calendar integration. Connect the account and
select Sync calendar on an assigned scheduled interview. The existing scheduler
or `php artisan calendar:dispatch` queues due synchronization; the worker
checks current tenant authorization, interviewer assignment and account
revocation version before HTTP. No automatic sharing of every interview.
This uses separate OAuth consent (not Socialite login or Passport issuance),
session-bound single-use state, PKCE, five-minute intent expiry, limited
`calendar.events.owned` scope and OpenID UserInfo subject binding. Access and
refresh tokens use encrypted Eloquent casts and never enter jobs or responses.
Refresh is serialized per user, one refresh after a 401. Reconnects must use
the original Google account to avoid editing events in a different calendar.

Only a generic private interview event and its UTC start/end times are sent,
not candidate data or meeting links. A persisted deterministic Google event
ID and ownership marker make insert/reconcile safe after a lost response.
Reschedule updates it, cancellation deletes it when still authorized, and
completed interviews preserve their history. Revision checking prevents a
concurrent edit from clearing newer pending work. Transient failures are retried
with bounded backoff; a failed record can be requeued using the Sync calendar
button after resolving its problem. Local disconnect removes tokens and stops
future synchronization, but does not remotely revoke consent or delete events:
remove access/events in Google separately. Session revocation invalidates
stored authorization. If access is removed, events already on Google may
require manual removal. No bidirectional import, invites, Meet generation,
or external free/busy requests are included.

### External recruitment partner

Use the signed webhook contract above as the notification channel for a
reference recruitment platform; it can acknowledge a lifecycle event and
retrieve authorized job listings from the existing Passport third-party API.
Follow [Task 2B](phase-8-task-2b-auth-integrations.md) to provision the OAuth
client, authorize a verified recruiter using authorization code + PKCE
and request scope `partner:jobs:read`. Use the scoped access token for
`GET /api/v1/partner/companies/{company}/jobs` and match the job ID from
the event. Client credentials remain for partner status only: they do not
grant tenant job access. HMAC credentials authenticate webhook messages, not
human accounts or API data. This is a functional reference partner protocol,
not a live integration with a named commercial ATS.

## Tests and rollout

```bash
php artisan test --filter=SearchWebhookCalendarTest
php artisan test
php artisan schedule:list
```

Tests use SQLite, a mock Scout engine and fake HTTP responses. They exercise
stale results, queue reconciliation, rollback, retries, signatures, timestamp
checks, deduplication, failure recovery, OAuth state/PKCE, encrypted tokens,
refresh, reschedule, cancellation and tenant access revocation.
Before production, run a real MySQL FULLTEXT migration and query, test a
private Meilisearch service including completed indexing tasks, exercise a
real Google test account and partner receiver, verify shared cache locks,
and review dependency advisories. These live-service checks require
credentials/infrastructure not included in this patch.
