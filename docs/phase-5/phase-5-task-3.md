# Phase 5 Task 3 — Redis

Base main: ff95eb05b333bba0e94759d937325270df0c14a1 (Task 2 committed).
Database notification/report jobs, queue retries, job middleware, delivery
constraints and report access controls are retained. No changes to business
Actions, notifications, report generation or delivery guarantees.

## Local topology

| Purpose | Laravel Redis connection | Local TCP | DB | Prefix | Policy |
| --- | --- | --- | --- | --- | --- |
| Queue | queue | 127.0.0.1:6379 | 0 | jobportal:queue: | noeviction, AOF everysec |
| Cache data | cache | 127.0.0.1:6380 | 0 | jobportal:cache: | allkeys-lru, disposable |
| Locks | queue_locks | 127.0.0.1:6379 | 2 | jobportal:locks: | noeviction |

The queue/cache instances are physically separate Redis processes; logical
databases and prefixes alone do not isolate memory or eviction. The cache
store's lock connection is deliberately on the non-evicting queue server for
Task 2 WithoutOverlapping when CACHE_STORE=redis. With CACHE_STORE=database,
its locks remain in MySQL/the application database. Do not change the cache
lock store while old and new workers are concurrently processing the same
jobs. SQL constraints and report run tokens remain the integrity guarantees.

Standalone Redis, not Redis Cluster. The legacy Redis 'default' connection
remains for compatibility; the Redis queue uses the explicit 'queue' connection.
Use unique prefixes per environment; do not repurpose existing Redis URL
credentials for these two new services. For Horizon in Task 4 select the
non-evicting connection for Horizon metadata as well.

## 1. Start local services

Host PHP (8.2+) requires the PhpRedis extension. On Ubuntu install the extension
matched to the actual PHP version, e.g. for Ubuntu 24.04 PHP 8.3:

    sudo apt install php8.3-redis
    php --ri redis
    php -m | grep -E 'redis|pcntl'

Restart PHP-FPM or Apache if applicable; verify the web and CLI PHP versions and
extensions separately. No Predis/Composer package is required for PhpRedis.
Use the supplied local-only Compose file with Docker/Compose installed:

    docker compose -f compose.redis.yml up -d --wait
    docker compose -f compose.redis.yml ps
    docker compose -f compose.redis.yml exec redis-queue redis-cli ping
    docker compose -f compose.redis.yml exec redis-cache redis-cli ping

If port 6379/6380 is already occupied, choose different **loopback** port mappings
in compose.redis.yml locally and match .env. Do not reuse an existing production
Redis. The local services are intentionally unauthenticated and bind to loopback
only. Never deploy this Compose file as production infrastructure. Production
requires restricted networking, ACL/auth, TLS as appropriate, monitoring,
capacity headroom, durable volume/backups, and recovery planning. Keep credentials
only in .env/secrets; the committed example has no credential values.

Queue AOF everysec reduces loss on restart but can lose recent writes on a
crash. noeviction causes write rejection at the memory limit; it does not
guarantee delivery. Cache values may be evicted without affecting queue memory.
Keep lock expiry and timeouts bounded; monitor both instances independently.
Do not run docker compose down -v or FLUSHDB/FLUSHALL on a queue instance.

## 2. Configure before switching

Keep QUEUE_CONNECTION=database and CACHE_STORE=database during preflight. Add
the new Redis settings from .env.example manually (don't overwrite .env).
QUEUE_CONNECTION remains database in the committed example to prevent an
accidental cutover. REDIS_QUEUE_CONNECTION=queue; REDIS_QUEUE_BLOCK_FOR=2;
REDIS_QUEUE_RETRY_AFTER=150; REDIS_READ_TIMEOUT=10. Existing job timeout 60,
lock lease 120, worker timeout 75 all stay unchanged.

    php artisan config:clear
    php artisan jobs:redis-check

The checker uses live PhpRedis PING/INFO/CONFIG GET, verifies queue and cache
server run IDs differ, lock DB/prefix separation, queue noeviction + AOF,
cache TTL round-trip and real lock contention/placement. Uses only random
short-lived keys it owns and returns nonzero on failure. INFO/CONFIG GET
require suitable permissions; this local diagnostic fails closed if the server
doesn't permit verification. Output contains no hostnames, passwords or payloads.
The command reports the *effective* queue/cache config, not merely .env values.

## 3. Safe database-to-Redis cutover (local maintenance window)

1. Verify previous database worker tests first, then stop new job producers
   (web writes, scheduler, other CLI writers, service/API producers). For web
   use php artisan down in the disposable development environment. Stop any
   automatic producer/worker restarts as appropriate. Back up the DB.
2. Keep old QUEUE_CONNECTION=database, old cache store and same prefix; inspect
   all queue names and failed database jobs using the read-only command below.

       php artisan jobs:database-queue-status
       php artisan queue:failed

3. Run old workers against listed queues (include any unexpected custom names
   after verifying them), even during maintenance.

       php artisan queue:work database --queue=notifications,default,reports --tries=5 --timeout=75 --force --stop-when-empty

   Delayed/released jobs may not yet be available and reserved jobs may have
   crashed. Wait for their availability/retry_after and continue draining.
   Investigate failed jobs, retry only approved UUIDs with queue:retry; the failed
   job's original connection is used. Do not clear pending jobs or move opaque
   serialized payloads. Resolve permanent failures deliberately according to
   business outcome; never silently forget them.
4. Stop old workers gracefully (queue:restart with the OLD cache configuration
   or stop supervised processes explicitly); confirm no database workers or
   producers remain. Run the final check:

       php artisan jobs:database-queue-status --require-empty

   Any ready, delayed, reserved or failed database job blocks cutover. The
   snapshot is valid only with producers stopped.
5. Change local .env QUEUE_CONNECTION=redis. Independently decide CACHE_STORE:
   keep database initially to isolate the queue experiment; optionally set
   CACHE_STORE=redis when old workers are stopped. Rebuild/clear config.
   Check effective runtime and start a Redis worker:

       php artisan config:clear
       php artisan jobs:redis-check
       php artisan queue:work redis --queue=notifications,default,reports --tries=5 --timeout=75

   Don't simultaneously start composer dev's worker unless intentional. Bring
   the app up (php artisan up) and restart producers after verification. Submit
   a test report and application, verify pending then completed and inspect DB
   notifications and test email. Keep failed_jobs and job_batches in MySQL.
6. Roll back only after stopping producers and gracefully draining Redis ready,
   delayed/reserved/failed work in the same way. Use queue:failed and counts
   below; resolve failures on their original Redis connection. Never switch back
   and strand pending Redis jobs. Keep the durable volume until verified.

Inspect queue sizes without payload content (use the actual configured prefix,
DB and ports; these are Compose defaults):

    docker compose -f compose.redis.yml exec redis-queue redis-cli -n 0 LLEN jobportal:queue:queues:notifications
    docker compose -f compose.redis.yml exec redis-queue redis-cli -n 0 ZCARD jobportal:queue:queues:notifications:delayed
    docker compose -f compose.redis.yml exec redis-queue redis-cli -n 0 ZCARD jobportal:queue:queues:notifications:reserved

Repeat for default/reports and any other queue names. Cache restart signal is
a cache entry and could be evicted; confirm workers actually stop, don't rely
on a cached signal alone.

## 4. Redis concepts (local cache server only)

Use unique demo keys, TTLs and cleanup. Do not run these on queue DB or real keys.

    docker compose -f compose.redis.yml exec redis-cache redis-cli

    SET jp:lab:string hello EX 60
    GET jp:lab:string
    TTL jp:lab:string
    HSET jp:lab:hash framework Laravel version 12
    EXPIRE jp:lab:hash 60
    HGETALL jp:lab:hash
    LPUSH jp:lab:list first second
    EXPIRE jp:lab:list 60
    LRANGE jp:lab:list 0 -1
    SADD jp:lab:set php redis php
    EXPIRE jp:lab:set 60
    SMEMBERS jp:lab:set
    ZADD jp:lab:rank 10 first 20 second
    EXPIRE jp:lab:rank 60
    ZRANGE jp:lab:rank 0 -1 WITHSCORES
    INFO memory
    CONFIG GET maxmemory-policy
    DEL jp:lab:string jp:lab:hash jp:lab:list jp:lab:set jp:lab:rank

String = scalar/serialized values or counters; hash = field/value map; list =
ordered items (Laravel ready queue); set = unique membership; sorted set =
scores (Laravel delayed/reserved queues); TTL = expiration; memory pressure
causes eviction on cache or rejects writes on noeviction. Redis is not the
source of truth for recruitment business records.

## 5. Integration and outage checks (disposable local services only)

    php artisan test --filter=DatabaseQueueCutoverTest
    JOBPORTAL_REDIS_TEST=1 DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= php artisan test --filter=RecruitmentRedisQueueTest
    php artisan test

The opt-in tests only migrate in-memory SQLite and use per-test Redis prefixes.
Three connection prefixes are verified before any writes; no FLUSHDB. Actual
Redis worker executes jobs, verifies notification replay and reports, delayed
retry following a forced mail failure, explicit client disconnect/reconnect,
and a timed 10-report workload. Mail and disk are faked. Record the measured
reports/s printed by the test; includes worker-command overhead and is not a
production load benchmark. Normal full regression suite skips this opt-in
suite unless requested. Run the Phase 4 gate against actual disposable MySQL;
then run the separate worker against a dedicated MySQL dev schema and local
Redis to validate cross-process operation.

Server outage exercise, not automated by the suite:
- With producers and workers stopped, create one test report with Redis queue
  and stop producers again before worker runs. Verify exactly one pending job
  using list/sorted-set counts. Give AOF time to fsync.
- docker compose -f compose.redis.yml stop redis-queue
- Run jobs:redis-check; expect nonzero. Verify cache still responds with
  docker compose -f compose.redis.yml exec redis-cache redis-cli ping.
  Do not submit real business operations during this outage: Task 1 post-commit
  dispatch remains best effort and enqueue failure may lose an event.
- docker compose -f compose.redis.yml start redis-queue
- jobs:redis-check should pass again; inspect pending job count and run worker
  to complete the existing report; verify one private file and completed status.
  A lost/failed job must be investigated, never recreated blindly.
- Optional cache-only outage: stop redis-cache, verify queue ping unaffected.
  With CACHE_STORE=redis the worker/application may encounter cache errors
  (restart signals, rate limits, etc.); do not claim automatic fallback. Task 5
  will handle noncritical cache read fallback. Restore cache, restart worker.

Record versions, queue/cache effective config (redact secrets), job counts,
test summaries, outage/recovery and measured throughput. Runtime unavailable
in review environment (no PHP/Composer/MySQL/Redis/Docker), so these steps
remain unexecuted. No GitHub writes; no Horizon or feature caching yet.
