# Phase 4 Task 2 — Job lifecycle

Pinned main: 1984bd2640c2fb16ff4c0360ff5ccbc4ea62f51c (Phase 4 Task 1).

Task 1 is present; the CompanyPolicy membership existence check is fixed.
Three integration regressions in committed main are also corrected here:
ManageCompanyMembership lived at app/ManageCompanyMembership.php despite its
App\Actions namespace; JobApplicationController lacked the ValidationException
import; MyJobApplicationController lacked the DB facade import.

## Lifecycle decisions

- New listings are drafts, independent of untrusted status/timestamp fields.
- Publish is an explicit action from draft. It sets published_at to the current
  application-clock time and optionally accepts a future expires_at entered in
  UTC. No arbitrary status writes, scheduled publication or implicit reopening.
- Close is an explicit action from an active published job even if applications
  exist; it sets closed_at. Closed and expired are terminal for the MVP.
- A published job is effectively expired as soon as expires_at is at or before
  now. Expiry is enforced in SQL and displayed in the dashboard without a
  scheduler. The persisted status remains published until a later expiry job
  materializes it (Phase 5), or archiving records the expired status.
- Archive is a soft delete, not an application deletion. Previously published
  jobs are retired before archive; restore never republishes. An archived
  draft can be restored as draft. Closed/expired jobs remain private.
- The existing rule preventing edits to jobs with applications is preserved.
  Edits cannot alter lifecycle fields.
- Public list/search/detail/related, application eligibility and query profiler
  share publiclyVisible(): resolved tenant, published, publication time reached,
  not soft-deleted, not closed, and strictly future or null expiry.
  Private recruiter and candidate history intentionally do not use this scope.
- Recruiter, company admin and owner with active verified membership can
  publish/close only their own resolved company jobs. Platform-wide privilege
  alone does not confer access.
- Publication, closure, update, archive, restore and application insertion lock
  the job row. Task 2 includes the minimal submission transaction and
  post-upload visibility recheck because introducing closure without it creates
  a race. Task 3 will complete durable withdrawal, state history and
  reconciliation. Unique constraint remains authoritative; no storage I/O
  is performed under the job lock. Authorization is checked after acquiring
  the lock; in-flight membership revocations remain a separate concurrency
  concern. No claim of exactly-once external file operations.

## Migration / deployment

Rehearse on a representative disposable MySQL clone with a matching private
storage backup. A maintenance window is required: pause HTTP writes, workers,
scheduler and any other writers; keep them paused until verification succeeds.
Backup and verify restore before deploying. Do not run migrate:fresh on real data.

The migration adds a draft-default status, nullable UTC datetime fields,
and an additive index (status, deleted_at, created_at, id). It does not drop
existing indexes or change legacy columns. Actual index benefit requires
EXPLAIN on the new query shape with realistic data.

Backfill:
- Previously visible, resolved non-archived listings become published, with
  published_at inferred from created_at (cutover time if absent/future).
- Previously archived listings become closed, with closed_at inferred from
  deleted_at. Do not infer a publication date for archived legacy records.
- Unresolved ownership stays draft and fails closed. No invented deadline.
- No job/application rows, ownership links or file paths are deleted.
- The one-time draft backfill assumes all writers remain stopped. DDL may
  partially commit on MySQL; check each column and index on interruption.
  Resume a failed migration only before reopening writes; never manually rerun
  up() after live drafts are created. The migration is intentionally forward-only
  because downgrading to old public queries could expose draft/closed jobs.
  Use a verified backup restore or forward repair instead of migrate:rollback.

```bash
php artisan down
php artisan optimize:clear
php artisan migrate:status
php artisan jobs:audit-integrity
php artisan migrate
php artisan jobs:audit-integrity
php artisan route:list --except-vendor
```

Inspect counts by status, verify previously public jobs and deliberately inspect
unresolved/archive cases before reopening. Check data and file counts match the
backup. Do not resume if the integrity audit or migration verification fails.

## Tests (disposable test databases only)

```bash
php artisan test --filter=JobLifecycleTest
php artisan test --filter=RecruitmentEssentialsTest
php artisan test --filter=TenantRbacTest
php artisan test --filter=DatabaseIntegrityTest
php artisan test --filter=CompanyOwnershipMigrationTest
php artisan test --filter=FileStorageTest
php artisan test
php artisan jobs:profile-queries
```

Factories retain explicitly published fixtures for existing public workflows;
use Job::factory()->draft() for a draft. Demo volume seeding aligns publication
timestamps with historical creation times and archives a subset as closed.
New tests cover lifecycle, hidden jobs, tenant isolation, archive/restore,
legacy backfill, expiry and deterministic close-during-upload. The existing
duplicate-insert simulation moves the winning insert before the losing
transaction rather than into its model hook (which would roll both back).
Neither simulation certifies real parallel MySQL behavior. Task 3 must test
two distinct sessions with a close/apply race and simultaneous applications.

Verified at delivery: every retrieved baseline file matched the pinned blob
hash; patch applied against a clean local baseline; whitespace checked.
No PHP/Composer/MySQL installed in authoring workspace. PHP lint, regression
suite, actual migration rehearsal and real parallel tests are pending.
No repository or production data changed.