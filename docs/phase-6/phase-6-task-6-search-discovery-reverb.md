# Phase 6 Task 6 — Search, discovery and real-time updates

Base: main `4780ca1` (Task 5 interviews). Keep Blade/session auth, Eloquent public visibility and tenant scopes, Phase 5 scheduler/queues/notification delivery and post-commit domain events.

## Search and discovery

- Public catalogue: filter by title/description/company, category, experience, normalized or legacy location, work arrangement, employment type and required skills. Selected skill IDs are ANDed; skill name and location text are additional filters. Bounded selectors include selected values outside the first 100. Pagination preserves filters. Only published, resolved, non-archived, non-expired jobs are visible.
- Structured salary uses range overlap (job maximum >= requested minimum and job minimum <= requested maximum), same currency and pay period, with no exchange or period conversion. Legacy salary filters are kept separate and cannot be mixed with structured salary. Amounts are not inferred for unpopulated legacy fields.
- Recruiter job creation/editing can set work arrangement, employment type and 20 skills from the existing skill catalogue. Duplicate jobs copy skills. Existing lifecycle restrictions still apply; adding skills to published jobs with applicants is not permitted through edit. Legacy rows with missing work arrangement/skills are not guessed.
- Company-scoped candidate discovery requires verified active recruitment membership and explicitly discoverable, verified profiles. Search name/headline, skills, location and experience in months. No resumes, contact details or application history; no shared caching. The existing private profile policy also protects the detail page.
- Save up to 20 owner-scoped searches. Criteria are immutable after save (run/adjust/save another search); rename, opt into/out of alerts or remove. Search criteria validated by the same rules for all three entry points. Revision checks prevent stale preference updates.
- Alerts are opt-in in-app daily digests of newly published matches since the last successful check, not email/SMS. Query live visible jobs, count matches and use deterministic notification IDs; a transaction commits the cursor and notification together. Stale jobs after enable/disable/delete do nothing. An invalid saved filter is disabled rather than silently broadened. The saved search list displays the most recent check; run it for current results. The hourly scheduler catches up on missed runs; daily timing is approximate.
- Recommendations are opt-in, private to the candidate (including private profiles), and generated only when candidate skills exist. Reuse the new job skill data. Rank by number of matching skills then publication recency, top 50, excluding previously applied jobs. Recompute daily or after skills change, revalidate visibility, overlap and prior applications on every read. Disable clears stored results. No ML/AI, personal sensitive data, or paid dependency.

The existing `RECRUITMENT_SCHEDULER_ENABLED=true` flag enables both hourly discovery dispatchers. Alerts -> notifications queue; recommendations -> default queue. Existing shared unique locks, retries, backoff and worker/Horizon infrastructure are reused.

## Reverb (after ATS and interviews)

Backend scaffolding, server configuration, authenticated channel endpoint and frontend Echo/Pusher dependencies are in the patch. The PHP runtime and Composer were not available in the authoring workspace, so install the Reverb package locally; this intentionally leaves composer.json/lock unchanged until Composer performs real dependency resolution.

```bash
composer require laravel/reverb:^1.0
npm ci
php artisan migrate
```

The supplied config/reverb.php already configures the server; do not run install:broadcasting (it may add a duplicate auth route or overwrite custom files). Set local .env values before building:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=jobportal-local
REVERB_APP_KEY=replace-with-random-public-key
REVERB_APP_SECRET=replace-with-long-random-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_ALLOWED_ORIGINS=localhost,127.0.0.1
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
RECRUITMENT_SCHEDULER_ENABLED=true
```

Generate independent random key/secret; never commit .env. VITE values are public; never include the secret there. Run `php artisan config:clear` then `npm run build`. In separate terminals run `php artisan reverb:start`, the existing queue worker (or Horizon) and scheduler/cron. For production use TLS at a WebSocket-capable reverse proxy, loopback/private Reverb listener, explicit allowed origins and correct public VITE host/port. Keep client-originated event messaging disabled. Single Reverb server by default; do not enable Redis scaling without configuring a dedicated shared non-evicting coordination topology.

| Channel | Access | Content |
| --- | --- | --- |
| catalogue (public) | Anyone | Generic refresh after publication, closure, expiry |
| users.{id}.applications (private) | Verified owner of user ID | Generic refresh after application submission/status change; candidate status page reloads |
| companies.{id}.recruitment (private) | Verified active recruiting members | Generic recruiter activity banner; refresh to read live dashboard/applicants |
| companies.{id}.presence (presence) | Same company membership | Connected member count; authorized peers receive member IDs and generic recruitment role only |

POST /broadcasting/auth uses web/session/verified/CSRF middleware and a channel allowlist. Channel callbacks enforce current live company membership; platform admin never implies company access. Reverb checks origin and per-subscription authorization; existing authorized sockets are not forcibly disconnected when membership changes. Therefore event payloads contain only a refresh flag, not application IDs, statuses, candidates, job titles or other sensitive details; all real reads reauthorize over HTTP. Presence membership metadata may persist until reconnect. Delivery is best-effort after commit, not a durable outbox; database data and existing notification jobs remain canonical. When disabled, ordinary Blade workflows work without sockets.

## Verification

```bash
php artisan schedule:list
php artisan search:dispatch-alerts
php artisan search:dispatch-recommendations
php artisan test --filter=SearchDiscoveryTest
php artisan test --filter=RealtimeAuthorizationTest
php artisan test
```

Seven discovery feature tests and three Reverb authorization/event tests added: combined filters, incompatible compensation, visibility, pagination, job skill creation/copy, owner scoping, alert replay and recommendation filtering, unauthorized private/presence subscriptions and post-commit safe payloads. Verify the actual socket server with two browser sessions, revoke recruiter membership and reconnect, then change application status and verify candidate refresh/recruiter banner. PHP tests and actual Reverb transport could not be run here. Vite builds with and without a public test Reverb key succeeded; PHP source syntax checked with a JS PHP grammar parser (not the PHP runtime). Back up before running the forward-only migration.
