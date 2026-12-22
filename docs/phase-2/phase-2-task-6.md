# Phase 2 — Task 6: Database integrity and migration strategy

Baseline: main bccd994dfd2c31c196308fd6034baebf9bde9cbd (Task 5).

## Constraints and deletion behavior

| Invariant | Enforcement |
| --- | --- |
| One application per job/candidate pair | NEW unique (job_id, user_id), replaces Task 5 nonunique pair index; other candidate/job cursor indexes remain. |
| One legacy employer per known owner | NEW unique employers.user_id, nullable preserved; aligns with User::employer() HasOne. |
| One membership per company/user pair | Existing composite unique; a user can join several companies and a company can have several recruiters. |
| One candidate profile per user | Existing unique user_id. |
| One skill per candidate | Existing composite primary key. |
| Unique file metadata | Existing unique resumes(disk, path). |
| Referential integrity | Existing foreign keys; restrictive on durable business records, cascade only on profile -> candidate_skills. |

The application unique key protects even direct Query Builder inserts and concurrent requests. The precheck provides UX, but a losing insert receives a duplicate response and its private upload is cleaned up. The database constraint allows a new submission after the existing application is hard-deleted; durable withdrawal and reapplication rules are Phase 4.

Existing foreign keys are deliberately unchanged: hard-deleting jobs with applications, referenced users, companies with memberships, profiles with resumes, and referenced skills is rejected. Soft-deleting a job keeps its applications. Cascading candidate skill links does not delete the underlying skills. Storage operations are not part of a SQL transaction. The resume-owner match, valid membership role/status (enum values), authorization and active-owner count are business invariants; pair/FK constraints alone do not enforce them. The read-only audit detects invalid role/status and resume-owner mismatch; authorized write workflows and stronger constraints where warranted belong to subsequent phases.

## Safe rollout on an existing database

1. Rehearse against a disposable, representative database clone, including migration rollback and restore. Back up DB and corresponding private uploads; verify restoration. Do not run migrate:fresh on an existing database.
2. Stop application writes, queue workers and scheduled writers during preflight and DDL. Assess index-build lock/disk/time impact for your MySQL version and table size; large production datasets may require a separately managed online DDL rollout.
3. With Task 2–5 migrations installed, deploy this code and run:

   ```bash
   php artisan jobs:audit-integrity
   ```

   Nonzero exit is blocking. Missing optional legacy mappings are informational, not invented or automatically filled. The audit lists up to 20 conflicting pairs/owner IDs without exposing CV paths.

4. If duplicates exist, inspect every member of each affected group with parameterized queries (example using placeholders):

   ```sql
   SELECT id, job_id, user_id, created_at, updated_at
   FROM job_applications
   WHERE job_id = ? AND user_id = ?
   ORDER BY created_at, id;

   SELECT id, user_id, company_name, created_at
   FROM employers
   WHERE user_id = ?
   ORDER BY id;
   ```

   Resolve explicitly with the business owner: determine the canonical application, export/archive entire duplicate rows and associated documents securely, check incoming references, and reconcile only after a reviewed transaction and retention decision. Do not select MIN(id) blindly, delete CVs automatically, or merge employers by company name. Legacy employers with the same owner may represent different companies; mapping/retaining each company and its jobs requires an explicit Phase 3 migration. Leave unresolved cases blocked.
5. Re-run audit; once clean, migrate and audit again:

   ```bash
   php artisan migrate
   php artisan jobs:audit-integrity
   php artisan migrate:status
   ```

   Migrations independently check duplicates and throw before altering the corresponding index. The application index is created before removing the weaker index; rollback reinstates the old index first. MySQL DDL can implicitly commit and one migration can succeed before another fails: inspect schema/state, not just migration log, before retry or rollback. Never disable foreign keys as a shortcut.
6. Validate on staging; resume writers after success. Rollback removes the new uniqueness protection, so only do so if required and keep writes paused until the application/storage behavior is reconciled.

## Phase 3 handoff

No existing ownership or document rows are backfilled automatically here. Phase 3 creates verified legacy employer -> company mappings, company memberships and job creator/company links, reconciles nullable links, then moves controller and policy authorization to company ownership. Do not infer creator, salary period/currency, candidate documents or company identity from legacy strings. Phase 4 owns application state transitions and job/application locking. Audit compensation separately using the Task 4 command.

## Factories, seeders and profiling

Only use a disposable local/testing database. `php artisan db:seed` now appends a small coherent demo (3 companies, 30 candidates, 30 jobs, 120 applications); it no longer creates the old fixed TJ Test account. The volume command defaults to 30 companies, 3,000 candidates, 3,000 jobs, and 24,000 applications. Each company has an owner and two recruiters; candidates have three skills each. One popular job receives one application per candidate; other jobs are randomly sampled without replacement. A subset is soft-deleted for historical queries. The volume seeder deliberately does not insert fake document metadata or CV files. ResumeFactory is metadata-only, for DB tests; never serve its fixture paths as uploaded files. Generated users have the factory's development password.

```bash
php artisan jobs:seed-volume --confirm
# Larger load, adjust to local resources:
php artisan jobs:seed-volume --companies=100 --candidates=10000 --jobs=10000 --applications-per-candidate=10 --confirm
php artisan jobs:audit-integrity
php artisan jobs:profile-queries
```

The command appends, does not truncate; not transactional across the whole seed, so use disposable databases and rebuild if interrupted. Seed data includes both company links and legacy employer links for profiling only; company authorization cutover is not implemented.

## Tests

```bash
php artisan test --filter=DatabaseIntegrityTest
php artisan test --filter=RecruitmentArchitectureTest
php artisan test --filter=QueryEngineeringTest
php artisan test
```

Run on SQLite (default phpunit.xml) and separately on an isolated disposable MySQL test database. Clear cached config, set process environment DB_CONNECTION=mysql and dedicated DB_DATABASE/DB_USERNAME/DB_PASSWORD before invoking PHPUnit; verify the effective connection first. RefreshDatabase can migrate/reset the configured database. Never point tests at production. The SQLite-only migration preflight test makes DDL changes inside its test transaction; MySQL migration rehearsal must instead be performed on a disposable clone outside a test transaction. The duplicate-upload test simulates an interleaving at the model event; it is not a real parallel-session test. Perform real concurrent submission tests with two MySQL sessions and review EXPLAIN/EXPLAIN ANALYZE using the volume seed.

Verification at delivery: patch applicability and whitespace checked against the retrieved main source. PHP/Composer/MySQL unavailable in authoring environment; Laravel/PHP integration tests and real MySQL migration, concurrency and query plans require local verification. No production data modified.