# Phase 8 Task 1 — REST API architecture

## Scope

Read-only public job discovery, using the existing `publiclyVisible()` and
`filter()` scopes, JobPolicy, and shared JobSearchFilters validation. No
tenant-private routes, candidate data, application writes, or new authentication
mechanisms are exposed. Those require Task 2's authentication and authorization
design. No new dependencies, migrations, or changes to Blade routes.

## Endpoints

| Method | Path | Success | Purpose |
| --- | --- | --- | --- |
| GET | /api/v1/jobs | 200 | Paginated public job summaries |
| GET | /api/v1/jobs/{job} | 200 | Public job details and skills |

HEAD is supported automatically for GET routes. Other methods are not
implemented (405 for a matching path). Unknown paths/versions and missing or
non-public job IDs return 404. The read endpoints do not change domain state.
A baseline named rate limiter permits 60 requests per minute per IP across the
two endpoints (429 with retry headers). Configure trusted proxies separately
before deployment behind a reverse proxy; do not trust arbitrary forwarding
headers.

## Filtering, pagination and sorting

All parameters are query parameters, not request bodies.

| Parameter | Rules |
| --- | --- |
| search | Title, description or company name; up to 200 characters |
| category | Existing IT, Finance, Sales, Marketing allowlist |
| experience | entry, intermediate, senior |
| location_id, location | Existing location ID or location text |
| employment_type, work_arrangement | Existing enum values |
| skill_name, skills[] | Skill name or up to 10 distinct existing skill IDs (AND semantics) |
| min_salary, max_salary | Legacy integer salary bounds only |
| salary_from, salary_to | Decimal range overlap with currency and salary_period (no FX conversion) |
| currency, salary_period | Currency code and hourly/monthly/annually; required together for structured salary range |
| page | Positive integer, default 1, max 2147483647 |
| per_page | 1–50, default 15 |
| sort | newest (default), oldest, title |

The API uses deterministic ordering: publication timestamp + ID for newest
and oldest, title + ID for title order (database collation). Offset pagination
returns current page, last page, total, and navigation links. An out-of-range
valid page returns an empty data array. Links preserve only normalized,
validated parameters and effective pagination options; unknown query
parameters are ignored. For high-volume/deep searches, plan cursor pagination
and search/index improvements in Task 6 rather than promising stable snapshots
across changing data.

## Response contract

Success responses use Laravel JSON Resources:

- Detail: `{"data": {...}}`
- Collection: `{"data": [...], "links": {...}, "meta": {...}}`
- Summary fields: id, title, company, category, location, experience,
  employment_type, work_arrangement, salary, published_at, expires_at, links.
- Detail adds description and skills. Related records are explicitly
  projected and eager loaded; creator, employer ownership, pivot data,
  applicant data, moderation internals and other database fields are excluded.
- Enum values are machine-readable, dates are ISO-8601 UTC, monetary decimals
  are strings, and missing values are JSON null. Legacy salary amounts are
  integers with unspecified units/period; they cannot be compared to structured
  monetary values. Job descriptions are user content: render as text or
  sanitize before inserting into HTML.

Errors are JSON even without an Accept header:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "details": {"per_page": ["The per page field must not be greater than 50."]}
  }
}
```

| HTTP | Error code |
| --- | --- |
| 400 | bad_request |
| 401 | unauthenticated |
| 403 | forbidden |
| 404 | not_found |
| 405 | method_not_allowed |
| 409 | conflict |
| 422 | validation_failed (or unprocessable_entity) |
| 429 | too_many_requests |
| 500 | server_error |

Non-validation errors have empty object details. Protocol headers such as
Allow and Retry-After are preserved. Unexpected exception messages and stack
traces are not returned even with debug enabled. Existing framework reporting
is left intact. Non-API exceptions use the existing Laravel rendering.

## Compatibility rules

Keep v1 field names, types, status semantics, enum meanings and error codes
stable. Add optional fields where backward compatible. Removing/renaming a
field, changing its type or semantics, or changing the baseline error shape
requires a new version (e.g. /api/v2) and an explicit client migration plan.
Do not make v1 depend on localized UI labels or the Blade-specific page cache.

## Verification

```sh
php artisan optimize:clear
php artisan route:list --path=api/v1
php artisan test --filter=PublicJobsTest
php artisan test
```

```sh
curl -i 'http://localhost:8000/api/v1/jobs?search=Laravel&per_page=5&sort=newest'
curl -i 'http://localhost:8000/api/v1/jobs?per_page=999'
curl -i 'http://localhost:8000/api/v1/jobs/1'
curl -i -X POST 'http://localhost:8000/api/v1/jobs'
```

The tests cover pagination, filters, tie-breaking, resource allowlists,
non-public job visibility (including inconsistent tenant mapping), validation,
404/405/429/500 responses, protocol headers, and unchanged Blade behavior.
The baseline API uses live reads, not the cached Blade catalogue.
Task 2 introduces authentication, scoped private endpoints and comprehensive
API security; Task 3 supplies formal OpenAPI and contract documentation.
