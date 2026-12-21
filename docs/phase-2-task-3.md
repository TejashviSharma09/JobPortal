# Phase 2 / Task 3 — Eloquent relationships

Base commit: 08329e57891360b8c5ae6be5aa1a1acd87d62109.

## Relationship decisions

- HasOne: User → optional unique candidate profile.
- HasMany/BelongsTo: Company ↔ jobs, Job ↔ applications, CandidateProfile ↔ resumes.
  Existing employer relationships remain until migration.
- BelongsToMany: User ↔ Company through company_memberships; profile ↔ Skill
  through candidate_skills (composite key).
- CompanyMembership is now a custom, incrementing Pivot model with an explicit table.
  Keep role/status fully guarded. For writes, use a trusted membership service/policy
  and explicit assignments. Do not pass request arrays to attach, sync, or forceFill.
  The guarded pivot is not suitable for generic updateExistingPivot(attribute array)
  or sync with changed attributes; use explicit authorized assignments and save.
- HasManyThrough: Company → job_listings → job_applications, including archived
  jobs for historical ATS reporting; User → candidate_profiles → resumes.
- HasOneThrough: do not force it into the current schema. User's location can be
  loaded via candidateProfile.location; a single company owner is not enforced.
- Polymorphic relations: defer until a cross-entity feature actually needs one.
  A resume belongs to a candidate profile, so a dedicated FK is stronger than morphs.
- JobApplication::job includes trashed listings. Public Job queries still exclude them.

## Queries

The new CompanyRecruitmentQueries service is deliberately not exposed through routes.
It authorizes the requesting user against the selected company using active roles,
not legacy employer ownership. It returns paginated jobs with application counts
and paginated applicants with an optional skill slug, without exposing CV paths.
New company links must be populated before these reports cover legacy data.

```php
$queries = app(\App\Services\CompanyRecruitmentQueries::class);
$jobs = $queries->jobs($actor, $company);
$applications = $queries->applications($actor, $company, 'laravel');
```

Relation method builds a query; property loads/caches records:

```php
$job->jobApplications()->exists(); // existence, not hydration
$job->jobApplications()->count();  // SQL count
$job->loadMissing('jobApplications'); // explicit lazy eager loading
$job->jobApplications;             // cached collection, if loaded
```

Use with and withCount for lists. For per-user flags, use a constrained
withExists query rather than invoking hasUserApplied for every row.
Only average comparable salary currency and period:

```php
$company->jobs()->withAvg([
    'jobApplications as avg_inr_monthly' => fn ($q) => $q
        ->where('expected_salary_currency', 'INR')
        ->where('expected_salary_period', 'monthly'),
], 'expected_salary_amount')->get();
```

Do not use the salary query as a public endpoint; first authorize the selected company.
Task 5 will profile queries and enable strict lazy-loading detection after legacy views are audited.

## Boundary

No new migrations or UI routes. Existing policies/controllers stay as-is until the
coordinated Task 6 data backfill/cutover; in particular, legacy employer ownership and
CV access are still unchanged. Do not expose new company mutations or resume downloads
until membership, role, selected company and resume ownership checks are wired.

Run `php artisan test --filter=EloquentRelationshipsTest` then
`php artisan test`. Tests have not been executed in the patch environment because PHP
and Composer were unavailable.