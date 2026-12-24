# Phase 5 Task 2 — Jobs and database queues

Base main: 025c806e07037dbfb0ee4d8cb4ab47908e5d23d9 (Task 1 committed).
Existing jobs, failed_jobs and job_batches schemas were reviewed and reused.
Phase 4/5 runtime acceptance remains unverified in the review environment.

## Execution flow

ApplicationSubmitted (after commit) → discovered NotifyApplicationSubmitted
listener → SendApplicationConfirmation on notifications → database worker →
candidate/recruiter database notifications and candidate confirmation email.
This is a queued Job rather than a queued listener: existing events and Actions
are unchanged. The job calls sendNow for database notifications and sends a
Mailable within the worker, avoiding a second nested queued delivery.

GenerateRecruitmentReport on reports exports only the existing authorized
company counts (jobs, applications, each ATS status). No personal data or
untrusted spreadsheet cells. The report row stores pending/processing/completed/
failed/cancelled status; each attempt writes a server-generated UUID file on the
private disk. A run token guards publication from stale attempts. Recheck the
requester's current permission at generation, publication and every read/download.
Only the original requester can read/download, even within the same company.

Authenticated, verified web endpoints (session and CSRF):
- POST /companies/{company}/recruitment-reports (202 status URL; 503 on enqueue error)
- GET /recruitment-reports/{report} (JSON status, download URL when completed)
- GET /recruitment-reports/{report}/download (private CSV)

Use a session-authenticated client with the CSRF token; the POST body needs no
company ID or report path. This task adds endpoints, not a new dashboard UI.

## Delivery guarantees and limitations

- Jobs carry IDs only; reload the application, initial history, current company
  mapping, recipients and authorization before delivery. Deleted records are
  no-ops; revoked recruiters receive nothing; revoked report requests cancel.
- Database notification UUIDv5 is deterministic per application, recipient and
  notification class; the existing notifications primary key prevents duplicate
  inserts. This applies to new Task 2 notifications, not historical Task 1 UUIDs.
  Do not replay historical events without a migration/reconciliation plan.
- Unique mail delivery row per application and recipient; a transaction claims
  the row with a token and 120s lease. Email runs outside the database transaction.
  Mark sent only after the transport returns successfully; retry skips sent rows.
  A crash between send and record, or ambiguous provider failure, can send a
  duplicate. Email is at-least-once, not exactly-once; provider acceptance is not
  proof of final delivery. A durable outbox is deferred to Phase 7.
- Middleware reduces competing execution, but correctness uses unique database
  constraints and token-guarded reports, not cache locks alone. A worker timeout
  or infrastructure failure can leave unpublished report files for Task 6 cleanup.
- Database/queue outage before enqueue can lose a committed event; the Phase 1
  dispatch isolation remains, and no outbox guarantee is claimed. A report enqueue
  failure records failed status where possible; submit a fresh report request.
- Worker-generated failed_jobs messages are sanitized, with no exception chain or
  CV/contact data in payloads. Infrastructure failures may still be logged by the
  framework: deploy with APP_DEBUG=false, zend.exception_ignore_args=On, and no
  SQL binding/SMTP transcript logging for workers. Use private/configured logs.
- Candidate email uses the dedicated RECRUITMENT_CONFIRMATION_MAILER (array sink
  by default for local/tests; no real email is sent by array). For real delivery
  configure smtp with MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, scheme
  and MAIL_FROM_ADDRESS securely in .env. The job refuses a logging transport
  and refuses array in production. Never commit credentials.

## Run locally (disposable data)

    php artisan migrate
    php artisan config:clear
    php artisan event:clear
    php artisan event:list
    php artisan queue:work database --queue=notifications,default,reports --tries=5 --timeout=75

Set QUEUE_CONNECTION=database, DB_QUEUE_RETRY_AFTER=150 and CACHE_STORE=database
in local .env. Use a local mail catcher SMTP if inspecting mail, or the array
sink for tests. Do not use the default log mailer for confirmation delivery.
Worker job timeouts are 60s; lock/claim expiration 120s; retry_after 150s.
Keep the timeout below retry_after and transport I/O timeout below job timeout.
The composer dev command now consumes named queues. Do not also run another
consumer unless intentional. Stop old workers prior to a config/code switch;
restart after deployment and use a supervisor in production.

    php artisan queue:failed
    php artisan queue:retry <failed-job-uuid>
    php artisan queue:restart

A failed report can be retried from failed_jobs; it transitions back to processing.
Inspect report state and disk access, not just whether the jobs row disappears.

## Integration tests

    php artisan test --filter=RecruitmentDatabaseQueueTest
    php artisan test --filter=RecruitmentDomainEventsTest
    php artisan test

The new suite uses DatabaseMigrations (no wrapping test transaction),
Queue/Notification/Mail fakes for assertions, and Artisan queue:work --once
against the actual database queue. It verifies enqueue only after commit,
worker delivery, replay, recipient revocation, deleted records, bounded reports,
cross-tenant denial, mail failure/backoff/retry and a forced final report
failure followed by queue:retry. The forced report test sets attempts to 4 to
exercise the final-attempt path without waiting. Mail is faked in these tests;
this does not prove an external transport works. Repeat under the Phase 4
disposable MySQL gate with real MySQL and no production data. For separate
process verification use a disposable local MySQL database, local SMTP capture
and a real worker in a second terminal. Check jobs/failed_jobs rows before and
after, then stop the worker. Record commit, database engine/version and results.

Review workspace lacks PHP, Composer and MySQL; tests are written but NOT run.
Only static patch checks were performed. No repository writes.
