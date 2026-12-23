# Phase 3 / Task 2 — Company ownership migration

Base main: efa92219dcf9ce9a027adc0aada502955f89ce02.

Task 1 is present on main, but its three email verification routes were missing
from routes/web.php. They are restored here; no new identity features added.
Also corrected two missing increments in the existing compensation audit.

## Schema and source of truth

- `employers.company_id` is the durable approved legacy-to-company mapping.
  Legacy employer IDs and owner IDs remain stored, including soft-deleted jobs.
  A company may map multiple legacy employers only after each is verified.
- `job_listings.company_id` is the tenant key. A retained non-null employer_id
  must agree with the approved mapping. Unresolved/conflicting rows are excluded
  from recruitment queries, private access, public detail/list and new applications.
  Candidate-owned historical applications remain available. A new job sets company_id
  and created_by from the authorized company and actor; employer_id may be null.
- `created_by` records the actor for new jobs. For legacy jobs with missing creator,
  the original employer-owner is used as a provenance proxy because the legacy
  write path permitted only that owner. Preserve non-null IDs; leave unknown IDs
  null and report. Where records show ownership changes, review manually.
- Active owner/admin/recruiter membership is required for company recruitment.
  Viewer, invited, suspended and missing membership deny access. The old employer
  policy denies legacy writes and its middleware is removed. Object routes use
  their stored tenant, never a selected company from a request or session.
- Selection is an explicit company_id on list/create routes, re-authorized on
  every request. Single active company is the only automatic default. Links
  preserve company_id; direct object routes authorize the resource itself.
  New company onboarding grants owner membership only in a newly created company.
  No linking or role changes based on names or supplied privilege fields.
- Preserve soft-delete/restore, private file download, application history,
  no-edits-with-applications constraint, pagination and cursor applicant lists.
  Membership mutation workflows, fine-grained RBAC and platform admin are Task 3/Phase 4;
  cross-request in-flight revocation and concurrency need realistic DB testing.

## Safe rollout — maintenance window required

Do not deploy the tenant-only route code against an unreconciled live DB.
Take a database  private upload backup and verify restore. Rehearse on a
representative disposable clone, including foreign keys/indexes and actual
row counts. Pause application writes, workers, schedulers and other writers.
Run the Phase 2 audit and reconcile duplicates before migrations. No migrate:fresh.

```bash
php artisan down
php artisan optimize:clear
php artisan jobs:audit-integrity
php artisan migrate
php artisan jobs:migrate-company-ownership
```

The last command is a dry run. It reports one result per employer and global
unresolved job/creator counts. A plain unlinked employer with a known owner and
no matching company name or membership is eligible for its own isolated company.
A consistently pre-linked company is reused only if that legacy owner already
has an independently verified active owner membership. Names never authorize
joining an existing company. Missing owners, conflicting linked job IDs, name
matches and possible pre-existing memberships require review.

```bash
# Apply the reviewed safe mappings:
php artisan jobs:migrate-company-ownership --apply

# Examples for one reviewed employer; dry run first:
php artisan jobs:migrate-company-ownership --employer=12 --company=7
php artisan jobs:migrate-company-ownership --employer=12 --company=7 --apply
# If verified as a separate company with no pre-linked jobs:
php artisan jobs:migrate-company-ownership --employer=12 --new-company
php artisan jobs:migrate-company-ownership --employer=12 --new-company --apply
```

IDs above are examples, not data from your database. For an existing company,
independently verify the legacy owner's identity and provision an active owner
membership via a reviewed administrative procedure before explicit mapping.
Never reactivate suspended memberships automatically, merge records by name, or
overwrite conflicting non-null tenant links. Ownerless and conflicting rows must
be resolved with the business owner; keep unresolved rows inaccessible. Re-run
until the global unresolved job count is zero, and review every unresolved employer
and unknown creator. Each employer backfill is transactional and repeatable,
not one global transaction; a partially successful run is expected when some
records need review. Same-name employers may require additional explicit review
after another row is mapped. No records or CV files are deleted.

```bash
php artisan jobs:migrate-company-ownership --apply
php artisan jobs:audit-integrity
php artisan migrate:status
php artisan jobs:audit-compensation
```

The new schema migration keeps the employer FK restrictive while changing
nullability. MySQL DDL may implicitly commit (including the drop/recreation of
the legacy FK); if anything fails inspect actual schema and constraints before
retry. Verify the FK still exists, invalid employer IDs are rejected, and
archive/restore does not change application counts. Rollback refuses to remove
the approved mapping or make company-only job rows invalid. After cutover use
a tested backup restore or forward repair, not a destructive rollback.
Only resume writers after regression checks, reconciliation and confirmation
of access by legitimate owners. `php artisan up` when ready.

## Catalogue and compensation transition

Canonical category is categories.id/name when linked. Backfill supported legacy
categories using their known labels and canonical slugs; report/resolve slug
conflicts and unmapped values separately. New writes sync the validated legacy
label and category_id; filters use linked category name, otherwise legacy label.
Canonical structured location is location_id and the referenced display name.
Free text stays legacy unless the recruiter explicitly selects a known location;
no country/region is guessed. Basic form lists up to 100 catalogued locations,
including the previously selected location on edit; searchable catalogue later.

Canonical structured job compensation is salary_min, salary_max, currency and
salary_period when complete. New or legacy-only jobs can enter the explicit
currency code, period and maximum; legacy salary remains the minimum/compatibility
amount. Existing structured amounts are preserved (not silently overwritten by
legacy salary edit). Complete ranges render with their currency and period;
partial or absent data is labelled legacy units unspecified. Currency is checked
for three-letter format; full ISO currency catalogue validation and structured
salary filters/editing follow later. No currency/period inferred from old numbers.
Legacy-only salary filters exclude structured/partial compensation rather than
comparing incompatible units. Applicant expected salary structured fields are
displayed when present; legacy average excludes structured entries. Applicant
compensation entry and complete recruitment workflows are Phase 4. No salary
data is dropped or converted.

## Verification commands

Before testing ensure isolated DB credentials; RefreshDatabase must never target
a real DB. Run SQLite and a disposable MySQL database, and rehearse migration on
a clone with legacy data, including archive/restore, unresolved and conflicting
mapping, multiple recruiter access and private file download.

```bash
php artisan route:list --except-vendor
php artisan test --filter=IdentityBaselineTest
php artisan test --filter=CompanyOwnershipMigrationTest
php artisan test --filter=DatabaseIntegrityTest
php artisan test --filter=EloquentRelationshipsTest
php artisan test --filter=QueryEngineeringTest
php artisan test
```

Re-run the query profiler on realistic data (company dashboard and public list
now include tenant reconciliation). The previous EXPLAIN timings are not
evidence for these changed queries. No PHP/Composer/MySQL in the preparation
environment; only pinned-source, patch application and whitespace checks executed.
No production data or GitHub branch was modified.