# Phase 8 — Tasks 4 and 5 (selective implementation)

## Task 4 — External HTTP integration

A deliberately small operational example uses Laravel's HTTP client to look up a public GitHub portfolio profile on demand:

```sh
php artisan integrations:github-profile USERNAME
```

The command is CLI-only and read-only. There is no new public API, automated candidate score, database storage, tenant-data export or background integration. It returns the canonical username and profile URL, not an assertion of identity or employment suitability. Existing Socialite OAuth calls already have bounded Guzzle timeouts; do not blindly retry OAuth code exchange or payment requests.

### Implementation

- GitHubProfileClient uses fixed HTTPS api.github.com/users/{username}, strict username validation, HTTP GET, explicit API version/Accept/User-Agent, 2-second connection and 5-second request timeout per attempt.
- Optional GITHUB_PORTFOLIO_TOKEN is a separately configured least-privilege service credential. Public profiles can be retrieved without it. Never place tokens in query strings, source control, logs or user input. Pass through config/services.php; configure via environment/secrets and rebuild config cache.
- No redirects, so an upstream redirect cannot carry credentials to another service. A renamed username may need manual correction.
- Two attempts maximum, 200 ms delay only for connection failure or HTTP 502/503/504. No retry for 401/403/404/429, redirects or invalid response. On rate limits wait according to provider guidance rather than retry immediately.
- Status and response validation are explicit. Return only a validated login and a locally constructed HTTPS profile URL. Failures are mapped to safe reasons; never attach raw upstream exceptions, bodies or credentials.
- HTTP fakes prevent real requests in tests. Test success, credentials, retries, exhausted retries, connection failure, non-retryable status, invalid input/response and sanitized errors.

Reference: https://docs.github.com/en/rest/users/users and https://laravel.com/docs/12.x/http-client

Circuit breakers, advanced resilience/observability, async provider jobs and actual partner/calendar integration are deferred.

## Task 5 — Local private document storage audit

The project already has private local storage, authorized recruiter CV downloads, owner-only resume downloads, saved resume snapshots, upload validation (server-detected PDF MIME, PDF extension, 2 MiB), UUID filenames, quotas, and durable pending CV upload reconciliation. Preserve them.

Existing web routes (session authentication, verified email, CSRF for writes):

| Route | Access |
|---|---|
| POST /resumes (multipart resume) | Candidate's own private resume |
| GET /resumes/{resume} | Verified resume owner |
| POST /job/{job}/application (multipart cv or resume_id, expected_salary) | Eligible applicant |
| GET /job-applications/{jobApplication}/cv | Active recruiting membership in the application job's company; withdrawn applications denied |

New safeguards:

- Disable framework file-serving on both local and private disks. Both currently point to storage/app/private; only storage/app/public is linked to public/storage. Never create a symlink to the private root or configure a web-server alias to it.
- Explicit private permissions for CV and resume writes and snapshots, and private directory visibility.
- Downloads follow the existing policies before resolving any storage file. CV paths must match the application job ID and generated UUID namespace, or legacy cvs/{generated-basename}.pdf. Unexpected paths, traversal or references to other job namespaces are denied. Resume paths must match the candidate ID and UUID namespace.
- Stream attachment with no-store and nosniff headers. Missing files return 404; storage read failures before streaming return 503 rather than exposing internal paths. Failures during transmission cannot undo already-sent bytes.
- Tests exercise actual file bytes (forged claimed MIME), extension, size, private visibility, denied foreign paths and missing/unreadable documents. Existing policy tests cover owner/recruiter access and tenant boundaries.

Deployment: run the web server from public/ only, ensure the application user owns the private storage directory and existing files are inaccessible to unrelated OS users, and back up private documents securely along with the database. Do not modify old private file filenames without reconciling metadata. Legacy uploads cannot be retroactively bound to a job by path alone; review legacy metadata during a future migration. MIME and extension validation are not malware scanning or proof that a PDF is harmless.

S3, IAM, presigned URLs, lifecycle/retention policy and malware scanning are deferred. No cloud provider packages, credentials, storage migration or public document routes are added.

## Verify

```sh
php artisan optimize:clear
php artisan test --filter='GitHubProfileClientTest|PrivateDocumentHardeningTest|FileStorageTest|RecruitmentEssentialsTest|TenantRbacTest'
php artisan test
```

GitHub is mocked, not called live during automated testing. The command is ready for manual testing with network access. Tests use SQLite and fake/local storage; verify real deployment directory permissions separately.
