# Phase 2 / Task 5 — Query engineering

Base commit: e4faf0478eee934ea9fbde350e2d8d9ede8516ff.

## Actual query patterns

Phase 1 already introduced pagination, eager loading and count/average aggregates.
No observed per-row query in the active applicant view: the employer is authorized once
in its controller and the separate download route authorizes every download.
Do not claim N1 improvements where they were already handled.

- Reuse Job::cardColumns() for public listings, employer dashboard and candidate
  history. Retain IDs and policy fields needed to hydrate eager relationships.
- Keep public numbered pagination and candidate/employer dashboard offset pagination.
  Employer applicants use cursorPaginate(10) ordered by ID descending: insertion
  order rather than timestamp order. ID is unique and non-null; legacy timestamps
  are nullable. Cursor pages have next/previous links, no total or page number.
  Inserts above the cursor do not shift the next page. This is not a snapshot.
- Use local/testing lazy loading prevention and page regression tests.
- Keep the existing legacy salary average until the coordinated data cutover.
  Do not mix future structured currency/period values.

## Index choices

| Index | Columns | Purpose |
|---|---|---|
| jp_jobs_public_idx | deleted_at, created_at, id | active public list |
| jp_jobs_category_idx | deleted_at, category, created_at, id | category equality  ordered page |
| jp_jobs_employer_idx | employer_id, created_at, id | legacy employer dashboard |
| jp_jobs_company_idx | company_id, created_at, id | company recruitment dashboard |
| jp_apps_user_idx | user_id, created_at, id | candidate history |
| jp_apps_job_user_idx | job_id, user_id | application existence |
| jp_apps_job_cursor_idx | job_id, id | applicant keyset |

No unique application constraint yet: Task 6 must audit duplicates and replace
jp_apps_job_user_idx with a unique pair. Check SHOW INDEX after the new migration:
InnoDB FK support indexes may become redundant or be automatically replaced.
The explicit cursor index guarantees the useful prefix remains even when the
single-column FK index is replaced; if existing job_id index supplies the same plan,
consider dropping only the redundant index after validating FK requirements.
Rollback recreates FK support where MySQL/MariaDB needs it.

We do not add indexes for every combination of salary/experience/category.
Salary range can conflict with chronological ordering; experience is low-cardinality.
Leading-wildcard LIKE searches on title/description/company name cannot generally
seek ordinary B-tree indexes; full-text changes search semantics and is deferred.
Measure candidate indexes on realistic MySQL data before deployment.

## Reproducible profiling

Apply code before running the new index migration to capture a baseline on a
development/staging DB; then migrate and repeat the same command and IDs.

```bash
php artisan jobs:profile-queries --job-id=1 --user-id=1 --employer-id=1 --company-id=1 --offset=10000
php artisan migrate
php artisan jobs:profile-queries --job-id=1 --user-id=1 --employer-id=1 --company-id=1 --offset=10000
php artisan jobs:profile-queries --job-id=1 --user-id=1 --offset=10000 --analyze
```

Choose populated sample IDs, including a busy job; omit unavailable IDs rather than
profile empty joins. --cursor-id lets you supply a known boundary. Without it, the
diagnostic command derives the boundary from the offset if the row exists.
EXPLAIN estimates plans; MySQL 8.0.18 EXPLAIN ANALYZE executes the SELECT and
reports actual timing/rows/loops. Both commands reject production environments.
SQLite uses EXPLAIN QUERY PLAN, and MariaDB uses ordinary EXPLAIN.
Look for key selection, estimated/actual rows, loops, sort and temporary operations.
Page data plans exclude paginator count SQL and separate eager-loading queries;
the route query tests cover query count. Measure both before drawing conclusions.

### Synthetic SQLite experiment (executed during patch preparation)

`python3 scripts/benchmark_recruitment_sqlite.py`

30,000 jobs, 150,000 applications; one job has 30,000 applications. In-memory
SQLite 3.55, deterministic synthetic data; baseline includes simple FK indexes
to approximate existing MySQL FK indexes. Median of 15 warmed executions,
milliseconds, one illustrative run. This is not a MySQL or Laravel benchmark.

| Query | Before ms | After ms | Observed plan |
|---|---:|---:|---|
| Public listing | 6.851 | 0.010 | scan/sort -> indexed lookup |
| Category listing | 3.307 | 0.010 | scan/sort -> indexed lookup |
| Employer dashboard | 0.101 | 0.004 | removed temporary sort |
| Candidate history | 0.006 | 0.005 | removed temporary sort |
| Exists | 0.002 | 0.001 | composite covering lookup |
| Deep applicant offset | 0.675 | 0.650 | FK index still scans offset |
| Deep applicant cursor | 0.006 | 0.006 | existing FK  rowid keyset |

The cursor and offset queries return the same page in the controlled fixture
(offset 20,000 versus id < 10,001, descending). The cursor is the main deep-page
optimization; the additional explicit cursor index was not needed by SQLite.
The synthetic dataset and timings are not guarantees of production response time.

## Query Builder, subqueries, collections and streaming

The profiler includes a company-specific leftJoinSub aggregation, keeping jobs
with zero applications. Eloquent withCount uses a correlated scalar subquery.
Use Eloquent for policies, relationships and casts; use Query Builder for scalar
reports, grouped aggregates and bulk data audits when model hydration is unnecessary.
The compensation audit uses Query Builder  LazyCollection with bounded samples:

```bash
php artisan jobs:audit-compensation --batch=1000
```

Counts legacy-only rows, structurally complete rows, and rows needing review.
No currency conversion or data writes; format checks are not ISO validation.

```php
// Bounded ordinary collection after a UI query
$ids = $jobs->getCollection()->pluck('id');

// Each callback gets an independent bounded batch.
DB::table('job_listings')->select('id')->chunkById(1000, function ($rows) {
    // Process/export a batch without storing the full table in PHP.
});

// LazyCollection: iterate over ID-based chunks.
foreach (Job::query()->select('id')->lazyById(1000) as $job) {
    // Read-only side effect or incremental export.
}

// Cursor: one query, no eager loading; PDO may buffer the result internally.
foreach (DB::table('job_listings')->select('id')->orderBy('id')->cursor() as $row) {
    // Suitable when the result size and driver buffering are understood.
}
```

For bulk jobs, checkpoint the last ID, bound batches and design idempotent writes.
Do not mutate ordering/filter columns while using offset-based chunking.

## Validation

```bash
php artisan migrate
php artisan test --filter=QueryEngineeringTest
php artisan test
```

Runtime Laravel/MySQL tests were not executable in the patch preparation environment.
The SQLite experiment is a separate, synthetic plan check.
Task 6 will provide full-volume Laravel factories/seeders, constraints and migration
verification against MySQL. No authorization cutover or destructive migration here.