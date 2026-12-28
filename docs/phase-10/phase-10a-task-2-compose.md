# Phase 10A — Task 2: Docker Compose

Reviewed main at 6f0b8dd9d466cfe559759815caa2d706d1462f62 (Task 1 Dockerfile applied). Reuse its final app target and UID/GID 10001. Do not change the standalone compose.redis.yml or host Supervisor setup.

## Service topology

| Service | Purpose | Persistent data | Access |
| --- | --- | --- | --- |
| mysql | MySQL 8.4, dedicated non-root application account | mysql-data | backend only |
| redis-queue | Queue, Horizon metadata and locks, Redis 7.4, AOF everysec, noeviction | redis-queue-data | backend only |
| redis-cache | Rebuildable catalogue cache, allkeys-lru, no snapshots/AOF | disposable tmpfs | backend only |
| migrate | One-shot schema migrations, then existing jobs:horizon-check | no additional volume | backend only |
| app | Laravel temporary local HTTP process | app-storage | 127.0.0.1:18080 by default |
| horizon | Existing notifications/default/reports supervisors | app-storage | backend only |
| reverb | WebSocket server | no additional volume | 127.0.0.1:18081 by default |
| scheduler | schedule:work; one instance | app-storage | backend only |

Data services do not publish host ports. The backend network is internal; app and Reverb additionally join the edge network. Horizon and scheduler cannot reach public integrations in this local-only topology. Task 6/7 will design intentional egress for sandbox/production services.

One image tag and different commands, not four separate builds. Build only the app service before starting the rest. Migrations run from that same image and must succeed before the other app services start. Existing database queue rows must be drained before switching queue drivers; the migration service preflight and Horizon preflight deliberately block an unsafe cutover. Do not point this project at your existing DB or Redis.

The existing Laravel Redis connection options are honored: queue DB 0, lock DB 2, Horizon metadata DB 3 on a non-evicting instance, with separate prefixes; cache DB 0 on another instance. Default framework cache and sessions stay on MySQL to avoid eviction of critical state; catalogue cache uses Redis and scheduler mutexes use redis_coordination.

## Start the stack (local machine only)

Requires Docker Engine/Desktop with Compose V2, Python 3, access to image/package registries and a fresh disposable database.

~~~bash
python3 scripts/init_compose_env.py
# Generator creates .env.compose with 0600 permissions and never overwrites it.
# If ports conflict, edit only APP_HTTP_PORT and REVERB_HTTP_PORT in that file.
# Use a clean shell; exported environment variables take precedence over --env-file.
dc() { docker compose --env-file .env.compose -f compose.yml "$@"; }
dc config --quiet
dc build app
dc up -d --no-build
dc ps -a
dc logs migrate
~~~

Expected: migrate exits 0; other seven services are running (scheduler may be starting for ~1 minute). Visit http://127.0.0.1:18080 (or your chosen port). A 0 exit from up is not proof that all health checks pass; check ps after startup. Always use 127.0.0.1, not localhost, to match APP_URL and the Reverb origin allowlist. Do not publish port 9000: FastCGI is not HTTP. Task 3 uses Nginx/PHP-FPM instead of artisan serve.

Environment values are a deliberate local-only allowlist; existing host .env is neither mounted nor passed into containers. Only DB receives its root password. The example contains no credentials. Docker environment/command values are visible to privileged Docker operators; never publish the interpolated config or inspect output. Use Task 8 for production secrets/hardening. Do not regenerate APP_KEY or DB/Redis passwords for an existing stack; changing MySQL initialization variables will not rotate users in an initialized data volume. Keep the file backed up securely when retaining data.

Browser-facing Vite Reverb config uses 127.0.0.1 and the published WS port. Laravel publishes to reverb:8080 using internal Docker DNS. Reverb app key is public and must match at build time and runtime. Changing the public key or WebSocket port requires building and recreating all PHP-image services with matching values. Reverb secret is runtime-only. No OAuth RSA keys, real payment credentials, or real personal data; payments, mail delivery and external integrations are disabled. The production image excludes Faker, so do not run the existing Faker-dependent volume seeder in it. Use manually created synthetic accounts/jobs.

## Verification

~~~bash
dc ps -a
dc exec app php artisan migrate:status
dc exec app php artisan jobs:redis-check
dc exec app php artisan jobs:horizon-check
dc exec horizon php artisan horizon:status
dc exec scheduler php artisan schedule:list
dc logs --tail 50 scheduler
dc logs --tail 50 reverb
dc exec redis-queue redis-cli CONFIG GET appendonly maxmemory-policy
dc exec redis-cache redis-cli CONFIG GET appendonly maxmemory-policy
~~~

Use the health column in dc ps: MySQL executes SELECT 1 as its app user, Redis probes authenticated PONG, app uses HTTP /up (boot/liveness only), Reverb tries a real WebSocket handshake with the configured public app key and allowed origin, Horizon uses horizon:status. Scheduler requires an opt-in container-local heartbeat file refreshed by an actual scheduled callback; it does not prove every scheduled job succeeded. Check task logs and results separately. The heartbeat is disabled outside this Compose service.

For HTTP: run curl -fsS http://127.0.0.1:18080/up (substitute the configured port). Confirm the login page and static Vite assets in a browser. For WebSockets, open a page with data-realtime, verify the network WS connection is 101, and test an authorized private subscription and denied cross-company subscription. Use a synthetic user, manually verify email only in the disposable environment if required (mail is intentionally swallowed), and inspect Horizon as a verified platform admin using the existing trusted users:platform-admin command. No bypass to Horizon authorization is added.

### Exercise real worker execution without business mutations

Only on this fresh, isolated stack, use a guaranteed nonexistent report ID (0). Its job obtains an overlap lock, queries MySQL and returns without generating a report. First check the ID is absent; then dispatch and inspect the completed job in Horizon, not only horizon:status.

~~~bash
dc exec app php artisan tinker --execute='if (\App\Models\RecruitmentReport::find(0)) { throw new \RuntimeException("Probe ID is not empty"); } \Illuminate\Support\Facades\Bus::dispatch((new \App\Jobs\GenerateRecruitmentReport(0))->onQueue("reports"));'
dc logs --since 2m horizon
dc exec app php artisan queue:failed
~~~

Next test a legitimate report from the UI with a synthetic company/recruiter to verify private report creation/download across processes. A no-op job alone does not validate business behavior. Verify that the scheduler heartbeat becomes healthy and scheduled jobs run as expected.

### Persistence and isolation

~~~bash
# A disposable private marker, accessible to app and Horizon (not public/storage).
dc exec -T app sh -ec 'test ! -e storage/app/private/compose-task2-probe && printf ok > storage/app/private/compose-task2-probe'
dc exec -T horizon sh -ec 'test "$(cat storage/app/private/compose-task2-probe)" = ok'
dc up -d --no-build --no-deps --force-recreate app
dc exec -T app sh -ec 'test "$(cat storage/app/private/compose-task2-probe)" = ok && rm storage/app/private/compose-task2-probe'
dc port app 8000
dc port reverb 8080
dc ps
~~~

Only storage/app is shared. Per-container compiled views, logs and bootstrap/cache stay outside the shared volume. Private and public disks remain distinct. Docker initializes named-volume directory ownership from the image; do not chmod 777 or mount the host project over /var/www/html. Never publish mysql or Redis. Redis AOF everysec is not an exactly-once or zero-data-loss guarantee; retain existing retry/idempotency mechanisms.

## Stop, restart and troubleshoot

~~~bash
dc logs -f app horizon scheduler
# Ctrl-C stops log following, not containers.
dc stop
dc up -d --no-build
dc down
~~~

down retains named data volumes. Do **not** add --volumes except for deliberate destruction of the disposable environment after confirmation and when no data is needed.

If migrate fails, inspect dc logs migrate and fix the cause. Do not start worker/web containers with --no-deps to bypass it. A healthy dependency check gates initial Compose startup, not every connection after startup. Restart policies handle exited processes, not automatic restarts of unhealthy containers. Horizon's 160-second stop grace exceeds its configured 75-second timeout; the durable queue retry_after remains 150 seconds. The scheduler is one process with distributed mutexes; avoid scaling it in this task.

For a new local image, stop app/horizon/scheduler/reverb before migration, rebuild, then recreate the migrate service and wait for successful completion before bringing up the runtime services. Task 7 will implement the real serialized release, migration and rollback procedure; never use this local stack to deploy production.

## Acceptance gate

- [ ] All eight services have expected status (migrate exits successfully).
- [ ] MySQL migrations, Redis isolation and Horizon preflight pass.
- [ ] App /up, assets and browser WebSocket connection work.
- [ ] Horizon executes a job on the reports queue.
- [ ] Scheduler heartbeat and actual scheduled jobs verified.
- [ ] Storage persists across recreation; private files are not public.
- [ ] MySQL/Redis have no host ports; credentials stay untracked.

The patch authoring environment has no Docker/Podman/PHP runtime; YAML/anchor structure, the secret generator and patch application received static checks only. Run the acceptance gate on your machine.

Next: Task 3 — Nginx, PHP-FPM, request limits, static assets, proxying Reverb and OPcache. Replace the temporary HTTP server; retain the image/service topology.
