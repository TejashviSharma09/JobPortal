# Phase 10A — Task 1: Dockerize JobPortal

Reviewed main at `7b87a090950e479d7d2ef0b556b6b525d2eee2c9` (Phase 8 final payments, AJAX, maps and reviews).

## Why this image

- PHP 8.4: the production lockfile's JWT and PSR HTTP bridge dependencies require at least 8.4.1, notwithstanding the root PHP ^8.2 constraint. Do not use --ignore-platform-reqs. Align the declared minimum and refresh the lock in a later dependency-maintenance change.
- Node 22: Vite 7 needs Node 22.12+ (or 20.19+); the Node 22 image is build-only.
- PDO MySQL, PCNTL/POSIX (Horizon), Redis (phpredis), GD (Intervention Image), Intl, Zip and OPcache. Composer verifies all locked production platform requirements.
- Composer and npm use committed lockfiles. Node dependencies and Composer executable remain outside the final image; the final image contains PHP, production vendor packages, Blade views and built Vite assets.
- PHP FPM is the default process. Reuse the same image with different commands in Task 2 instead of bundling MySQL, Redis and a process supervisor inside the app.
- UID/GID 10001 owns storage and bootstrap/cache; code and vendor files remain root-owned. The only public storage link targets storage/app/public, not private resumes.
- No .env, credentials, SQLite databases, host dependencies, private uploads, or built local assets in the build context. Inject secrets at runtime; never use build args for secrets.
- No database migration, seed, OAuth key generation, or environment-specific config cache during image creation. Mutable base-image tags are acceptable for this learning task; pin reviewed digests and automate security updates before release.

## Build and verify

Run these from the root of JobPortal with Docker Engine/Desktop and outbound access to the package registries.

```bash
docker build --pull -t jobportal:phase10a-task1 .
docker run --rm jobportal:phase10a-task1 php -v
docker run --rm jobportal:phase10a-task1 php -m
docker run --rm jobportal:phase10a-task1 php-fpm -t
docker run --rm jobportal:phase10a-task1 php artisan --version
docker run --rm jobportal:phase10a-task1 sh -ec '
  test "$(id -u)" = 10001
  test ! -w artisan
  test -w storage/app/private
  test -w bootstrap/cache
  test -s public/build/manifest.json
  test ! -e .env
  test ! -e node_modules
  test ! -e public/hot
  test "$(readlink public/storage)" = ../storage/app/public
  php -r '\''foreach (["pdo_mysql","redis","pcntl","posix","gd","intl","zip","Zend OPcache"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing $ext\n"); exit(1); } }'\''
'
docker image history jobportal:phase10a-task1
docker image ls jobportal
```

Rebuild after a Blade-only edit and inspect the build output: unchanged composer install and npm ci layers should be cached. Revert the edit afterward.

## Volumes, networking and HTTP smoke test

FPM on port 9000 speaks FastCGI, not HTTP. Never publish that port. Until Task 3 introduces Nginx, temporarily override the command with Laravel's development HTTP server for a **loopback-only** smoke test. No real users, payments, external services or data.

```bash
docker network create jobportal-task1-net
docker volume create jobportal-task1-storage
docker run --rm --name jobportal-task1-smoke -d \
  --network jobportal-task1-net \
  --mount source=jobportal-task1-storage,target=/var/www/html/storage \
  -p 127.0.0.1:18080:8080 \
  -e APP_ENV=local -e APP_DEBUG=false \
  -e APP_URL=http://127.0.0.1:18080 \
  -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync \
  -e MAIL_MAILER=array -e BROADCAST_CONNECTION=log \
  -e APP_KEY="$(docker run --rm jobportal:phase10a-task1 php -r 'echo "base64:", base64_encode(random_bytes(32));')" \
  jobportal:phase10a-task1 php artisan serve --host=0.0.0.0 --port=8080
curl --retry 5 --retry-connrefused --retry-delay 1 -fsS http://127.0.0.1:18080/up
docker exec jobportal-task1-smoke sh -ec 'echo task1 > storage/app/private/task1-smoke'
docker stop jobportal-task1-smoke
docker run --rm --mount source=jobportal-task1-storage,target=/var/www/html/storage \
  jobportal:phase10a-task1 sh -ec 'test "$(cat storage/app/private/task1-smoke)" = task1'
docker volume rm jobportal-task1-storage
docker network rm jobportal-task1-net
```

These commands create and delete only dedicated Task 1 smoke resources. Do not use the test APP_KEY or smoke volume for staging. A fresh Docker-managed volume copies initial directories; existing volumes/bind mounts must be provisioned for UID 10001. The /up endpoint tests Laravel boot, not database, queues, Reverb or payment readiness.

## Reverb and future deploys

The current JS reads VITE_REVERB_APP_KEY/HOST/PORT/SCHEME. Build public values using --build-arg when Reverb is enabled; absent key intentionally disables browser connections. The runtime REVERB_APP_SECRET belongs only in service secrets. A future deployment that changes public Vite values requires an asset rebuild (or an explicit runtime-public-config refactor). Leave integration and search services disabled or safely configured until their deployment/testing tasks.

## Gate

- [ ] Image builds with both lockfiles; package discovery and FPM configuration pass.
- [ ] PHP modules, non-root UID and file permissions verified.
- [ ] Vite manifest and Laravel /up verified.
- [ ] Named-volume data survives container replacement.
- [ ] Cache behavior inspected.

Docker/Podman were not available in the patch authoring environment. These are required on-machine checks, not recorded passes.

Next task: Compose for app, MySQL, separate Redis queue/cache, Horizon, Reverb and scheduler with service-specific health checks, internal networks and persistent data. Task 3 adds the actual Nginx entrypoint and tunes FPM/OPcache. Keep the existing local-only compose.redis.yml and host Supervisor example unchanged for now.
