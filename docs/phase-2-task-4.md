# Phase 2 / Task 4 — Eloquent model internals

Base: 9e06d69ae33839cb4b5a7af24996e97e37d79be7.

## Changes and choices

- Native PHP string-backed enums for experience, employment type, work arrangement,
  salary period, and membership role/status. Existing experience values are unchanged.
  The old experience migration now freezes the identical literal values instead of
  depending on a mutable application model; this does not alter deployed schemas.
  The factory, validation rules, views and existing pivot test are updated for enums.
- DECIMAL casts return decimal strings, not binary floats. Salary integers remain
  compatible with old forms. New fields remain nullable until the later cutover.
- CurrencyCode custom cast normalizes codes and checks three-letter shape only.
  It does not verify membership in ISO 4217; validate an allowed currency list and
  paired amount, currency, and period at the application boundary.
- Location country code setter canonicalizes case; display_name is a computed,
  non-appended accessor. Valid country code membership still needs input validation.
- Local scopes: forExperience, filter, recruiting. The company policy uses the
  recruiting membership scope; pivot queries use the same enum role values.
  The existing Job SoftDeletes global scope hides archived listings from default
  queries. No implicit tenant global scope: company selection is explicit and
  authorized, and legacy rows have not yet been backfilled.
- JobApplication mass assignment permits expected_salary only. Ownership and CV
  paths use explicit trusted assignments in the existing upload flow. CV paths
  and avatar storage paths are hidden from default serialization; hidden is not
  encryption or access control. Do not pass untrusted request arrays to forceFill.
- Membership role and status remain fillable, as on the latest main; never pass
  user-controlled privilege changes into fill, attach, sync, or updateExistingPivot.
- User updating event resets email verification when email changes. Existing
  profile-controller password authorization and explicit reset stay in place.
- Archived legacy jobs can be restored by their employer via a PATCH route;
  applications remain intact. Company-linked jobs are deliberately denied by
  that legacy restore policy until tenant authorization cutover. Force delete
  is not exposed.

## Model lifecycle

A retrieved model is hydrated from database values, not mass-assigned. Eloquent tracks
attributes, original values and changes. Assigning a property changes in-memory state;
save persists it. fresh returns a new instance; refresh reloads the current instance.

```php
$job = Job::findOrFail($id);
$job->experience = ExperienceLevel::Senior;
$job->getOriginal('experience');    // original enum
$job->getRawOriginal('experience'); // original database string
$job->isDirty('experience');        // before saving
$job->save();
$job->wasChanged('experience');    // after saving
$job->getChanges();                // attributes changed by last update
```

Creating/saving/updating/deleting/restoring model events are not database constraints.
Mass updates/deletes, raw SQL and quiet saves bypass event handlers. Use explicit
transactions and invariants for bulk writes. Do not rely on model events for
authorization or irreversible file deletion. Keep the storage cleanup service.

## Preflight before model enum casts

Existing data must use the exact enum backing values. On a development copy,
inspect distinct values before application deployment:

```sql
SELECT DISTINCT experience FROM job_listings;
SELECT DISTINCT role, status FROM company_memberships;
SELECT DISTINCT salary_period, employment_type, work_arrangement FROM job_listings;
SELECT DISTINCT expected_salary_period FROM job_applications;
SELECT DISTINCT currency FROM job_listings;
SELECT DISTINCT expected_salary_currency FROM job_applications;
```

Unknown enum values cause a ValueError on access. Resolve them explicitly, not
by guessing. Null is permitted for the new nullable fields. Do not assume legacy
salary currencies/periods. No new migration is required.

## Validation

Run `php artisan test --filter=ModelInternalsTest`, then `php artisan test`.
PHP/Composer were not available in the patch environment, so runtime validation
remains pending. Task 5 will cover global lazy-loading detection and query profiling;
Task 6 will enforce database-level constraints and perform the coordinated cutover.