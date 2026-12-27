# Phase 5 Task 6 — Advanced queue patterns and scheduling

Base: main b539b789e42309fb676b76e3feafdb71c5bb2b9c (Task 5 Caching).
Existing jobs, failed_jobs, job_batches and report/mail delivery schema
verified from migrations. Add one reversible migration for user digest preference
(default false) and expiry/report lookup indexes; no new dependencies.

## Workflows

| Schedule (UTC) | Command | Effect |
| --- | --- | --- |
| Every 5 minutes | jobs:expire | Persist effective expiry via locked lifecycle transition |
| Daily 08:00 | jobs:dispatch-digests | Queue yesterday's digest per opted-in verified active recruiter and company |
| Daily 03:00 | jobs:cleanup-reports | Expire reports after 7 days, clean expired and abandoned report files |
| Every 5 minutes when queue is Redis | horizon:snapshot | Existing Horizon metrics |

Schedule jobs opt in with RECRUITMENT_SCHEDULER_ENABLED=true after migrating
and confirming queue worker and shared cache. RECRUITMENT_COORDINATION_STORE
must be database (default, shared primary DB and cache/lock tables) or
redis_coordination (shared durable queue_locks Redis connection, NOT Redis
business cache on port 6380). Use the same app/cache/Redis prefixes across
all instances. Schedule::useCache applies to Horizon's existing snapshot too.
Do not use array/file or the evictable cache for distributed mutexes.
Queue-specific WithoutOverlapping uses the default cache store (keep database
or a correctly configured shared durable lock connection). No scheduler lock
is a substitute for database integrity. withoutOverlapping TTLs are in minutes;
ensure commands finish within the lease at production volume.

Expiry uses a 100-row keyset scan and a separate transaction/row lock per job,
rechecks status and expiry, emits JobExpired only after commit, invalidates
Task 5 catalogue and related cache scopes. A close/archive or another expiry
may win first; the loser skips. Public listings and submission already enforce
effective expiry even when the scheduler is offline. No arbitrary job updates.

Digest is opt-in via the authenticated user's profile. It uses the database
notification channel (no mailing cost/recipient info in queue); the employer
dashboard shows the latest digest for its currently authorized company.
Each digest counts new applications in one completed UTC day; includes
historical archived jobs via tenant-resolved company relation. Avoid candidate
names, CVs, salary or individual application details. No email digest is added:
existing queued confirmation mailable remains unchanged; future channels
require separate opt-in and delivery ledger. Existing application notifications
are not switched off by the digest preference. Job re-fetches current user,
company, membership and preference; skipped on revocation or opt-out.
The policy still governs display, including historical notifications after
revocation. A concurrent revocation can race delivery, so no sensitive data is
included and dashboard auth is checked live.

SendRecruitmentDigest implements ShouldBeUnique with a one-hour durable lock
via uniqueVia, stable company/recipient/day identifier. Uniqueness suppresses
concurrent dispatch, not duplicate side effects. A deterministic UUID database
notification PK prevents repeat inserts even after lock release/expiry and
replay; retain notification records during the 30-day manual replay window.
Dispatch attempts include suppressed duplicates. Scheduler downtime does not
automatically backfill; operator can rerun a date (up to last 30 completed days).
If enqueue fails after a unique lock is acquired, wait for lock expiry or
inspect/recover the specific lock; never flush shared cache.

## Chains and batches

Operator-only (trusted shell; do not expose as public endpoint):

    php artisan jobs:batch-reports --actor-id=1 --company-id=1 --company-id=2

Replace IDs, ensure actor is an active authorized recruiter for EVERY selected
company. Max 20 distinct companies per batch. All requests are persisted
first, then Bus::batch dispatches one chain per company on the reports queue:

    GenerateRecruitmentReport -> NotifyRecruitmentReportReady

The existing report generator uses WithoutOverlapping and durable row/run
tokens. Batchable jobs use the existing job_batches table. The ready job
rechecks report completion, requester and tenant access; stable notification
UUID deduplicates, no path or recipient details in job payload or tags. If
generation fails the chain does not advance until successful retry; allowFailures
prevents one company's failed chain cancelling other companies. Inspect batch
progress and individual report status (a cancelled report may count as a
successfully handled job, not an exported file). Existing single-report HTTP
endpoint remains unchanged. Cancellation of batches prevents pending work
where checked; already-running jobs may finish. There is no public cancellation UI.
The batch is not an all-or-nothing business transaction: queue enqueue and DB
commit are not atomic across Redis; on dispatch failure pending records are
marked failed; previously queued work may still finish. Review IDs and queue
state before retry; re-running bulk command intentionally creates new requests.

Existing private status/download endpoints still enforce requester and current
tenant policies. Report-ready database notification is stored; operator can
use report IDs/status URL to inspect/download. No new aggregate PII export.

## File cleanup safety

Completed report status becomes expired after seven days. Commit terminal
status before deletion; deny downloads and prevent report generation retries
from resurrecting expired reports. Paths remain in DB if delete fails; next
execution retries. Delete only expected report-id/UUID.csv paths on private disk.
Foreign, recent, referenced and active run-token files are protected. Stream
Flysystem listing of reports/recruitment; only old (24h+) unreferenced UUID
attempt files are deleted under report row lock. An active worker's current
token is preserved even if abandoned for a long time; reconcile stuck worker
state explicitly after verifying no worker owns it. No CVs or pending upload
intents are automatically deleted; existing jobs:reconcile-cvs still requires
maintenance and all writers paused. Local private disk is currently used;
multi-node deployments must share private storage and DB. A download begun
before expiry may complete or race deletion; new requests deny expired reports.
Chunked scans and streamed listing bound memory, not total wall time: monitor
duration and lease; very large deployments need cursor-based scheduling.

## Run locally (disposable MySQL and Redis)

    php artisan migrate
    php artisan config:clear
    php artisan event:clear
    php artisan event:list
    php artisan test --filter=RecruitmentSchedulingTest
    JOBPORTAL_REDIS_TEST=1 php artisan test --filter=test_real_redis_digest_and_report_batch_chain
    php artisan test

Set RECRUITMENT_SCHEDULER_ENABLED=true in .env only after successful migration,
then config:clear. If running Horizon, restart gracefully after changing config
or job code (horizon:terminate under process supervision). If using database
queue, run an actual worker for notifications, default, reports instead; don't
run a second unintentional consumer on the same queues.

    php artisan schedule:list
    php artisan jobs:expire
    php artisan jobs:expire
    php artisan jobs:dispatch-digests
    php artisan jobs:dispatch-digests
    php artisan jobs:batch-reports --actor-id=1 --company-id=1
    php artisan jobs:cleanup-reports
    php artisan jobs:cleanup-reports
    php artisan schedule:run

Use disposable fixtures: expired and future jobs, two companies, opted-in
recruiters, revocation/opt-out before processing, old/current/abandoned report
files. Confirm expiry/event once, one notification per day/recipient/company,
two jobs per report chain, no foreign report and no duplicate file/effect
after retry. Confirm expired downloads 404 and active/CV files untouched.
Run schedule:run at a due minute (every fifth minute for expiry, 03:00/08:00
UTC for daily tasks) and check scheduler output and queue state. Manual
commands exercise workflows without waiting; they do not prove cron itself.
For a staging worker failure, use the Task 4 failure/recovery runbook; inspect
failed jobs and retry one through queue:retry or Horizon, never both. For batch
failures use queue:retry-batch <batch-id> only after verifying original failed
jobs and current report authorization. Retain job_batches metadata while work
is pending; inspect queue:prune-batches --help before pruning finished batches.
In local environment with Redis store active, inspect cache:prune-stale-tags
availability and run during maintenance if needed, never flushall.

Cron (one per server, app service account; shared cache elects one runner):

    * * * * * cd /absolute/path/to/JobPortal && php artisan schedule:run >> /var/log/jobportal-scheduler.log 2>&1

Use actual PHP CLI path, restricted log permissions, rotation and alerting on
nonzero failures. A single dedicated cron host is also valid. Monitor missed
schedules and queue lag. Keep worker timeout 75 < retry_after 150; individual
jobs 60s. Rebuild config/event caches on deployment. Stop scheduler flag before
rollback; drain queues that reference new job classes first, then revert code
and migration. Expired files cannot be restored by migration rollback; use
backups where retention policy permits.

## Phase 5 completion evidence

Record actual PHP and Composer version, php artisan test summary, MySQL schema
and transaction/rollback results, DB worker/Redis/Horizon results and recovery,
Task 5 benchmark (SQL count, ms, hit ratio), scheduler discovery/cron run,
duplicate dispatch, expiry and cleanup outcomes. Current environment lacks PHP,
Composer, MySQL, Redis and Docker. Patch applicability only; runtime acceptance
criteria and measured performance remain pending, including previous tasks.
