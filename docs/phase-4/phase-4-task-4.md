# Phase 4 — Task 4: Minimal ATS

Baseline: main commit 902678029e17956db8022d8a8edc5bdf169bedd7
(Task 3 — Application submission and withdrawal).

## Scope and decisions

Task 3 already introduced the enum, unique application pair, status history,
private snapshot storage, withdrawal, and MySQL contention harness. This task
reuses those tables and indexes: no new migration or dependency. Correct the
legacy-history test's migration path to the filename actually committed.

| Current status | Recruiter may transition to | Candidate may withdraw |
|---|---|---|
| Applied | Under review, Rejected | Yes |
| Under review | Shortlisted, Rejected | Yes |
| Shortlisted | Rejected | Yes |
| Rejected | None | No |
| Withdrawn | None | No |

No reopening, backtracking, or repeat transitions. Applied must be reviewed
before shortlisting. Recruiters can review existing applications after a job is
closed/expired; archived jobs remain readable, but recruiter status changes are
disabled until restored. Candidate withdrawal remains permanent, even after
archive. A candidate only sees their own history, without recruiter actor IDs
or names; the audit table preserves the authenticated actor, source and time.

PATCH job-applications/{jobApplication}/status uses the existing verified
session middleware and a dedicated FormRequest and policy. The action locks
job then application, reloads the actor and checks authorization again, compares
expected_status to the locked state, validates the transition and commits
status + audit together. Invalid or stale changes return validation errors
(422 for JSON); unauthorized changes return 403. No external I/O under locks.
No events, queues, notification or advanced analytics in Task 4.

Recruiting company job list supports search, effective job status (including
unpersisted expiry), and archive filters with stable five-row pages. Applicant
lists retain ten-row cursor pagination and optional status selection. Counts
are whole-company totals, independent of filters, including archived resolved
jobs and withdrawals; identity and tenant policy are checked before queries.
Counts are live, non-transactional reads (not a point-in-time analytical report).
Candidate history is paginated 20 per page; no additional per-row policy queries.

## Verification

Run from the Laravel repository in a configured disposable test environment:

```bash
git apply --check JobPortal-phase4-task4.patch
git apply JobPortal-phase4-task4.patch
php artisan test --filter=MinimalAtsTest
php artisan test --filter=ApplicationLifecycleTest
php artisan test --filter=TenantRbacTest
php artisan test --filter=QueryEngineeringTest
php artisan test
```

If Task 3 migration has not been applied, follow its duplicate audit, backup
and writer-pause instructions before migrating. Task 4 has no new migration.
Run the feature suite against isolated MySQL in addition to the default test
DB. Use the real contention harness as documented in Task 3 (dedicated migrated
database ending _race_test, isolated credentials and PHP pcntl):

```bash
JOBPORTAL_MYSQL_RACE_TEST=1 php tests/Support/mysql-application-race.php
```

## Phase 5 entry gate

- Registration/login, verified sessions and tenant authorization: implemented,
  runtime regression pending.
- Publish/close, search/apply/withdraw/review/shortlist/reject: implemented,
  feature tests and end-to-end manual smoke test pending.
- Unique application pair: present in migrations; real MySQL close/apply and
  duplicate contention harness still must run successfully.
- State history, stale status, transactional rollback and CV privacy: coverage
  added/retained; runtime test results pending.
- Two tenants and membership roles: coverage added/retained; run regressions.
- Advanced ATS, dashboards, OAuth and recommendations: intentionally deferred.

At delivery the pinned baseline source and patch application were verified
statically; PHP lint, Composer dependencies, Laravel test execution and MySQL
race execution are unavailable in this environment. Do not mark Phase 4
complete or start Phase 5 until the runtime gate passes.
