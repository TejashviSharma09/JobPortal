# Phase 5 Task 4 — Laravel Horizon

Base main: bccf28f51b2a84831b54bc05cbe2fea25be5a0e6 (Task 3 committed).
Locked Laravel v12.70.1, Symfony Process v7.4.21, Carbon 3.15.0, UUID 4.9.4.
Horizon v5.52.0 supports PHP ^8.2, Illuminate ^12|^13, Symfony Process
^7.4.5|^8.0.5 and requires ext-json, ext-pcntl and ext-posix, plus the Redis
driver already chosen in Task 3. Composer must resolve the actual dependency
graph, including laravel/sentinel. No dependency lock is fabricated.

Official docs: https://laravel.com/docs/12.x/horizon
Package metadata: https://packagist.org/packages/laravel/horizon

## 1. Install dependencies before applying the patch

From a clean checkout of main, stop active workers/producers first.

    php -v
    php -m | grep -E 'redis|pcntl|posix|json'
    composer require 'laravel/horizon:^5.52' --dry-run
    composer require 'laravel/horizon:^5.52'
    composer show laravel/horizon
    composer check-platform-reqs

Review Composer's actual changes and commit composer.json + composer.lock.
Do not ignore platform requirements or force unrelated package upgrades.
The patch supplies the customized config/horizon.php, application
HorizonServiceProvider, and Laravel 12 bootstrap/providers.php registration
equivalent to publishing the standard install scaffolding. Apply it AFTER
composer require (the composer.json patch edits scripts, not requires).
Do not run horizon:install --force or overwrite the customized files. If
learning the standard installer, run php artisan horizon:install in a separate
disposable checkout; this patch already delivers its customized equivalents.

    git apply --check JobPortal-phase5-task4.patch
    git apply JobPortal-phase5-task4.patch
    php artisan config:clear
    php artisan route:clear
    php artisan event:clear
    php artisan route:list --path=horizon

## 2. Runtime topology and supervisors

Task 3 queue Redis is durable and non-evicting; cache Redis is separate. Horizon
metadata uses 'horizon_meta' (the package constructs its reserved 'horizon'
connection), queue server DB 3, own HORIZON_PREFIX. Do not set a top-level
prefix on horizon_meta (PhpRedis would override Horizon's generated prefix).
Use environment-specific prefixes and DBs and do not share a production
Redis with disposable tests.

| Supervisor | Queues | Balancing | Local | Production starter |
| --- | --- | --- | --- | --- |
| notifications-supervisor | notifications | auto/time | 1–2 | 1–3 |
| default-supervisor | default | simple | 1 | 2 |
| reports-supervisor | reports | simple | 1 | 1 |

Dedicated capacity prevents reports from taking notification worker slots;
reports have a higher Unix nice value. This is not global preemptive priority.
Tune maxProcesses based on real CPU, memory, DB connections and queue wait,
not arbitrary scale. Each supervisor has 75s timeout, 5 tries, 15s fallback
backoff. Existing jobs retain 60s timeout, tries=5, backoff [15,60,120,180].
120s overlap lock/claim, 150s retry_after. Never make supervisor timeout lower
than an individual job timeout or greater than/equal to retry_after.
No duplication of job middleware, DB uniqueness or mail claims.

Copy new variables from .env.example manually; don't overwrite your .env.

    QUEUE_CONNECTION=redis
    REDIS_QUEUE_CONNECTION=queue
    REDIS_HORIZON_DB=3
    HORIZON_PREFIX=jobportal:horizon:
    HORIZON_NAME=JobPortal

CACHE_STORE can remain database or Redis independently. Start Task 3 Compose
services and verify previous database-to-Redis drain; don't abandon pending
or failed database jobs. Stop standalone Redis queue:work/listen processes
gracefully before starting Horizon. Horizon always consumes Redis regardless
of default queue, so the preflight requires queue.default=redis.

    docker compose -f compose.redis.yml up -d --wait
    php artisan config:clear
    php artisan jobs:horizon-check
    php artisan horizon

Or use composer queue:horizon (runs preflight first). Composer dev now runs
web server/logs/Vite ONLY. Run a worker separately. For database-only regression
use composer queue:database explicitly, not alongside a Redis Horizon master
unless intentionally draining distinct backends. Stop old producers/workers
before changing queue/cache configuration as documented in Task 3.

## 3. Dashboard authorization and monitoring

Open /horizon as a verified platform admin. Existing access-platform-admin
gate is evaluated against current database state. Web/auth/auth.session/
verified/can:viewHorizon middleware covers all dashboard routes including
JSON and retry/monitoring endpoints; Horizon's auth callback also checks
the same gate, with no local bypass. Use the existing platform-admin
provisioning command (check php artisan list and its --help) rather than
hard-coded email allowlists. Guest, candidate, company owner/recruiter/admin,
unverified admin, and revoked admin must not access operational data.
Do not expose Horizon publicly just because it is authorized; use HTTPS and
restrict network access in production. Job tags are static categorical tags,
never user IDs, applicant names, emails, CV contents or CV paths. Horizon
stores job payloads and failures; only trusted platform admins should see them.

Observe supervisors, queues, pending/recent/completed/failed jobs, wait times
and metrics. Metrics snapshots:

    php artisan horizon:snapshot
    php artisan schedule:list
    php artisan schedule:work

The only new scheduled task is horizon:snapshot every five minutes, when
QUEUE_CONNECTION=redis, with shared-cache scheduler locks. Use normal cron
schedule:run each minute for deployment; never run cron and schedule:work
concurrently unless intentional. No digest/expiry business scheduler yet.
Snapshot retention 288 (= 24h at 5-minute intervals), recent 60 min, failed
7 days. Horizon metadata is operational history not business truth or an
outbox. The MySQL failed_jobs table persists independently; retention policy
for it follows later. Monitor Redis memory because Horizon metadata shares
the non-evicting queue instance. Do not use horizon:clear or FLUSHDB to fix
failures; this can discard pending jobs.

    php artisan horizon:status
    php artisan horizon:supervisors
    php artisan horizon:pause
    php artisan horizon:continue
    php artisan horizon:terminate

After change/deployment use horizon:terminate for graceful master exit and
let the process manager restart with new code/config. Confirm no old process
remains before starting another; avoid fast termination overlap. For production
review deploy/supervisor/jobportal-horizon.conf.example, replace absolute paths,
run as unprivileged user with writable storage, provision actual Redis and
check jobs:horizon-check before enabling. stopwaitsecs=180 is deliberately
longer than all current jobs. Install/reload Supervisor deliberately in Phase
10 deployment, not here. Ensure its stdout logs are private and rotated.

## 4. Tests and failure/recovery exercises

    php artisan test --filter=HorizonAuthorizationTest
    JOBPORTAL_REDIS_TEST=1 DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= php artisan test --filter=RecruitmentRedisQueueTest
    php artisan test

The opt-in suite uses actual Redis, isolated in-memory SQLite, distinct random
queue/cache/lock/Horizon metadata prefixes, and horizon:work --once. It verifies
pending/completed tracking, retry-safe delivery, failure/failed report visibility
and dashboard retry, report generation, client reconnect, and recovery of an
unacknowledged reservation (advancing only its isolated reserved score).
It does not launch the Horizon master or simulate an OS crash; those require
a separate local process check. Mail and storage are faked. Repeat the Phase 4
MySQL entry gate on disposable MySQL, separately run a local Horizon master
with a dedicated MySQL DB, and record actual results.

### Manual failed report recovery

On a disposable environment pause Horizon, submit a report via the existing
authorized endpoint, check pending in /horizon, continue, check completed and
download. Opt-in automated test forces the fifth attempt to fail, then uses
the actual authorized Horizon retry route, ensuring completed report and one
file. Do not retry the same failure with queue:retry *and* Horizon Retry.
Horizon retry preserves original failure history and creates a new job UUID;
the business run token and notification idempotency still prevent duplicate
effects. Resolve original database failed-job entries separately if required;
don't clear the entire failed-job table.

### Actual worker process interruption (development only)

Use a disposable local Redis/DB and prefix, with no production jobs or
standalone worker. Test support class is available only with dev autoload.
Start the Horizon master with explicit test opt-in:

    JOBPORTAL_HORIZON_RECOVERY_TEST=1 php artisan horizon

In another terminal enqueue an isolated probe using tinker:

    $id = (string) Illuminate\Support\Str::uuid();
    Tests\Support\HorizonRecoveryProbe::dispatch($id)->onQueue('default');
    $id

Immediately read the started marker from tinker with the printed UUID:

    Illuminate\Support\Facades\Cache::store('redis')->get("horizon-probe:<UUID>:started");

The marker contains the **local test worker's PID** and attempt=1. The probe
sleeps 45 seconds on the first attempt only. Confirm the PID is the local
horizon:work process using ps -p <PID> -o pid,ppid,args; never kill a master,
an unrelated process, or any production worker. Only then, in disposable
environment, kill that exact worker with kill -KILL <PID> to mimic sudden loss.
Horizon should spawn a replacement; the reservation becomes eligible after
retry_after=150 seconds. Check supervisor status, reserved ZCARD for default,
and retry/complete in the dashboard. After recovery, tinker:

    Illuminate\Support\Facades\Cache::store('redis')->get("horizon-probe:<UUID>:completed");

Expect attempt >= 2. If first attempt already completed, do not kill anything;
repeat with a new probe. Markers expire after 10 minutes. The probe uses no
business/customer data and refuses non-local/non-test execution or missing opt-in.
Stop the test master via horizon:terminate and verify actual exit. Remove the
opt-in flag when starting ordinary Horizon.

### Results

Record actual Composer resolved version, platform extensions, test summaries,
scheduler discovery, dashboard authorized/unauthorized checks, supervisor
counts, pending/completed/failed history, retry, and process interruption/
recovery. Current review workspace lacks PHP, Composer, MySQL, Redis and Docker.
No package install, real worker, master, dashboard or tests were executed.
Static patch only; no repository writes.
