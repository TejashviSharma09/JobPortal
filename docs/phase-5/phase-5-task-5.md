# Phase 5 Task 5 — Recruitment caching

## Scope and keys

Keep the default CACHE_STORE and QUEUE_CONNECTION unchanged. Opt in with
RECRUITMENT_CACHE_ENABLED=true only after jobs:redis-check succeeds.
The named Redis store uses the separate evictable cache service (6380), and
atomic fill locks use queue_locks from Task 3 (non-evictable service, 6379).
No migration or new package is required. Roll back by disabling this flag and
rebuilding configuration; no business records or queue entries are removed.

| Scope (recruitment:v1: + scope + random generation) | Value | TTL |
| --- | --- | --- |
| public:catalogue | Unfiltered first-page job IDs and total | 30s |
| public:related:<company-id> | Top six visible IDs, excluding current job on read | 30s |
| company:counts:<company-id> | Numeric job and application status aggregates | 60s |

All keys hold locale-independent IDs and counts; titles, translations, full
models, CVs, user data and rendered pages are never cached. Query filters and
pages beyond page 1 are uncached. Existing application lists, reports and
security decisions remain live. The dashboard uses cachedCompanyCounts after
a fresh tenant policy check; companyCounts remains live for CSV reports.

A cache fill reads a random generation (expires in one day), then the value
under the scope's Redis tag. On miss a 15-second atomic lock allows one filler,
with at most one second of lock polling (plus network time). Double-check on
acquire. Other readers fall back to SQL on timeout; the lock owner alone
releases the lock. This limits cache repopulation, not DB concurrency under a
prolonged outage. Keep load times below the lease in practice. SQL failures
propagate; Redis failures are best-effort logged by exception class only.

## Commit and visibility

JobPublished / JobClosed invalidate the catalogue, company related pool and
company counts; ApplicationSubmitted / ApplicationStatusChanged invalidate
company counts. These are synchronous discovered listeners of existing
post-commit events; a notification enqueue exception is logged independently
so it does not prevent other listeners. Creating a draft invalidates counts
after commit. Edits are hydrated live, and archived jobs are included in
dashboard job totals; archive of a published job emits JobClosed. Reads in
an open DB transaction bypass cache. Rollback does not invalidate.

Each invalidation rotates the generation before flushing its scoped tag. A
late fill of the previous generation cannot be picked up by subsequent readers.
Generation expiry/eviction generates a fresh random token, never reuses a
default generation. Redis tags are not supported by database/file stores.
Old data expires; use the Laravel stale-tag pruning command periodically if
available (verify via artisan list; Task 6 will address scheduled maintenance).
Never flush a shared Redis DB.

Public list and related IDs are always hydrated through publiclyVisible()
against current SQL, including tenant resolution, publication status, deletion,
and effective expiry; related IDs also require the current company. Missing
cached IDs trigger a live query. The route-bound detail page retains its
existing live visibility check. Never use cache as proof of visibility or
authorization. This is not an atomic DB/Redis snapshot: a concurrent close
after the SQL visibility read may already be in an in-flight response.
A failed post-commit Redis invalidation, direct bulk change, or natural expiry
can temporarily leave old ordering/pagination totals or dashboard counts until
TTL; no cached closed/draft/expired row can bypass the SQL check. Newly
published jobs may be omitted for at most the normal TTL if invalidation
failed. An in-flight old-generation read can complete during invalidation.
Use primary DB reads for these checks (do not use lagging read replicas).
For bulk import/maintenance invalidate the relevant scopes after the commit,
or disable caching for the duration and wait for TTL before enabling.
Cache is acceleration, not business integrity or an exactly-once mechanism.

## Local validation (disposable development data)

    php artisan config:clear
    docker compose -f compose.redis.yml up -d
    php artisan jobs:redis-check
    php artisan event:clear
    php artisan event:list
    php artisan test --filter=RecruitmentCachingTest
    JOBPORTAL_REDIS_TEST=1 php artisan test --filter=test_real_redis_cache_tags_locks_and_invalidation
    php artisan test

Verify event:list shows InvalidateRecruitmentCache for all four event types.
For deployment rebuild event/config cache and gracefully restart long-running
processes (e.g. horizon:terminate under supervisor). Do not change the queue
driver. Use RECRUITMENT_CACHE_ENABLED=true in local .env, then config:clear.

### Baseline / after

Use the existing representative-volume seed command on a disposable MySQL
database (inspect php artisan jobs:seed-volume --help for its parameters).
Choose a verified recruiter and company where the recruiter has active
membership, ideally with many applications and published jobs.

    php artisan jobs:benchmark-cache --actor-id=1 --company-id=1 --iterations=30

Replace both IDs. Command runs the same live and warmed service workloads,
discards the warm-up from measurement, counts SQL and wall-clock including
Redis, prints per-workload hit ratio and checks equal results. Run on quiet
seeded data and repeat with representative volumes. Benchmark not full HTTP
rendering; related reads may not save SQL count since visibility and card
relations are always reloaded. Public catalogue saves the count query on
hits; dashboard saves the two aggregates but keeps authorization query.
Cold fills have extra work. If latency regresses, do not enable blindly.

| Workload | Live SQL/run | Warm SQL/run | Live ms/run | Warm ms/run | Hits |
| --- | --- | --- | --- | --- | --- | --- |
| Public catalogue | pending | pending | pending | pending | pending |
| Related jobs | pending | pending | pending | pending | pending |
| Dashboard counts | pending | pending | pending | pending | pending |

### Actual Redis outage

With a local development cache enabled, warm catalogue, related and dashboard.
Stop only the disposable cache service, not the queue/Horizon Redis:

    docker compose -f compose.redis.yml stop redis-cache

Check public list, job detail and authorized dashboard still return live SQL
data; unauthorized dashboard access remains denied. Publish/close and submit
an application; committed writes must succeed. Check no CV/recipient data
in cache failure logs. Then:

    docker compose -f compose.redis.yml start redis-cache
    php artisan jobs:redis-check
    php artisan jobs:benchmark-cache --actor-id=1 --company-id=1 --iterations=30

Check warm hit ratios, updated counts, visibility and queue/Horizon health.
If using persistent cache infrastructure rather than the disposable service,
stale values may survive restart until their TTL. Redis connect/read timeouts
from Task 3 bound network failures; outages can still increase latency.
Record measured results, failed-cache logs, actual MySQL/Redis test outputs
and any performance regression.

## Review status

Static patch prepared against main d771f8da4dd827fcde9a02558cd7a0fb403042f5.
No PHP, Composer, MySQL, Redis or Docker available in review workspace:
tests, latency results, Redis outage and actual integration verification pending.
