# Phase 4 Task 3 — Application submission and withdrawal

Pinned main: 482c44388f44f1d23e22891723944262bab3c58a. Task 2 lifecycle,
publication scope and shared job lock are present. Prior Task 2 corrections
are present. Existing jp_apps_job_user_unique is reused, not recreated.

## Business rules

- One application per (job_id, user_id) for its entire retained lifetime.
  A withdrawn application cannot be resubmitted. The prior destructive
  DELETE route remains only as a compatibility alias to withdrawal.
- New applications are Applied; Applied, UnderReview and Shortlisted
  can be withdrawn by the verified candidate. Rejected is terminal;
  repeated withdrawal is idempotent and does not add history.
- Full recruiter review/shortlist/reject transitions and history interface
  belong to Task 4. All five enum values are introduced now so withdrawal,
  initial history and later ATS share one schema. Initial and withdrawal
  history are written in the same transaction as the application change.
- Application history remains available even when the job is closed,
  archived or ownership under review. The candidate sees only their own
  application and salary; other candidates' salary aggregates are removed.
  Recruiter applicant listings display current status; counts represent
  all retained applications until Task 4 scoped status counts.
- Preserve private application CV snapshot on withdrawal for historical
  retention, but refuse recruiter download after withdrawal. Existing saved
  resume is untouched. No new download privilege for candidates; their saved
  resume download remains owner-only. Already-authorized in-flight downloads
  cannot be recalled. Retention/purge and compliance policy remain future work.
- Existing required integer expected_salary is preserved. Optional currency
  and period must be provided together; store the same amount in structured
  fields. Currency validation is syntactic, not a complete ISO catalogue.

## Transaction and storage consistency

SubmitJobApplication verifies visibility and duplicate before storage. The
candidate must own the saved resume and its server-generated private file must
be available, or upload a validated PDF. After upload/copy, transaction locks
the job (same lock as close/archive), reloads actor, verifies publication and
expiry, rechecks duplicates and saved-resume ownership/metadata, inserts the
application and initial history, and claims the CV. Unique violations are
classified as duplicates only if the pair actually exists. JSON duplicate
responses return 409; Blade duplicate and success redirect to own history
rather than a public job that may close before the redirect. Application writes
must not receive client ownership, status or file paths.

Withdrawal locks job (including archived) then application, re-authorizes the
current candidate and writes status  timestamp  history atomically. Future
ATS actions must follow the same order when both locks are needed; no slow
external I/O under SQL locks. Membership/email revocation of already-authorized
in-flight requests is not fully serialized here.

The pending_cv_uploads table records the generated UUID destination BEFORE
any file I/O. The service should be called outside any caller-owned SQL
transaction in production. The application transaction deletes the reservation
as it commits the application/history, so a crash or failed insert leaves a
retryable intent. Failed upload/copy/transaction attempts compensation outside
the lock. Before deletion use the write DB connection to verify intent remains
and no application or saved resume references the path. Missing intent means
the commit may have succeeded; never delete. Database/storage errors leave
the row for retry. No arbitrary filesystem scan or legacy orphan deletion.

Operational reconciliation is deliberately offline to avoid racing with
in-flight uploads. Default dry run is safe any time; apply only with HTTP,
scheduled jobs, queue workers, and ALL other upload writers stopped. Maintenance
mode alone does not drain in-flight requests. Back up DB/private storage first.

```bash
php artisan jobs:reconcile-cvs
# after backup, maintenance mode and fully draining/stopping every writer:
php artisan jobs:reconcile-cvs --apply --writers-paused
```

Reference-conflicting/invalid paths and failed deletes remain tracked and
require manual review; no blind deletion. The ledger covers application CV
uploads/copies from this task onward, not historical untracked orphans or
original saved-resume upload failures (Phase 4 Task 1). Phase 5 can introduce a
lease-based online reconciliation worker when needed.

## Safe rollout

Rehearse on representative disposable MySQL clone and private storage.
Take verified backups, enter maintenance, fully stop all writers.
Run `php artisan jobs:audit-integrity` and inspect duplicate groups explicitly.
The migration refuses missing unique pair constraint or unresolved duplicates;
retain/export original history and metadata securely and reconcile canonical
application records with business owner. Never automatically delete duplicates.

```bash
php artisan optimize:clear
php artisan migrate:status
php artisan jobs:audit-integrity
php artisan migrate
php artisan jobs:audit-integrity
php artisan jobs:reconcile-cvs
php artisan route:list --except-vendor
```

Legacy application rows become Applied; history is seeded with actor null,
source legacy_backfill and original creation time (cutover if absent). This
does not reconstruct previously hard-deleted applications. Existing rows,
CVs and timestamps remain unchanged. Migration is forward-only: returning to
the old destructive DELETE behavior would lose durable history. MySQL DDL can
partially commit: inspect schema and retry only while writes are stopped.
Do not use migrate:fresh on existing data.

## Verification

```bash
php artisan test --filter=ApplicationLifecycleTest
php artisan test --filter=JobLifecycleTest
php artisan test --filter=RecruitmentEssentialsTest
php artisan test --filter=DatabaseIntegrityTest
php artisan test --filter=TenantRbacTest
php artisan test --filter=FileStorageTest
php artisan test --filter=AuthorizationBaselineTest
php artisan test
```

Run on SQLite and isolated MySQL, never production. Previous deletion tests
are updated to assert durable retention. New tests cover atomic history,
withdrawal/idempotency, unauthorized actions, duplicate-after-withdrawal,
candidate privacy, storage intent/reconciliation and migration backfill.
Task 2 deterministic close-during-upload and duplicate race tests remain.

Real MySQL contention harness: requires PHP CLI pcntl, MySQL, Composer
dependencies, uncached config, APP_ENV=testing, and a dedicated empty migrated
database ending _race_test. Use separate DB credentials restricted to that DB.
Use the same DB env for migrate and script; verify database name first. Example:

```bash
# Explicitly set DB_HOST/DB_PORT/DB_USERNAME/DB_PASSWORD to isolated test values.
export APP_ENV=testing DB_CONNECTION=mysql DB_DATABASE=jobportal_race_test DB_URL=
php artisan config:clear
php artisan migrate --force
JOBPORTAL_MYSQL_RACE_TEST=1 php tests/Support/mysql-application-race.php
```

The harness forks independent PDO sessions; simultaneous uploads are released
towards the shared job lock and must produce one application/history/CV.
For close/apply, parent holds the job lock, releases the uploader towards
that row, closes and commits; child must reject, remove its pending CV and
leave no application. Temporary private storage is isolated. Fixtures remain
in the disposable DB for inspection; reset that dedicated DB before reuse.
The harness is not auto-run by PHPUnit and must pass before Phase 5 entry.

At delivery: pinned baseline blobs verified, clean-base patch applies and
git diff --check passes. No PHP, Composer or MySQL runtime available here;
PHP lint, Laravel tests, actual migration and real MySQL race execution
remain pending. No GitHub writes or production data changes.