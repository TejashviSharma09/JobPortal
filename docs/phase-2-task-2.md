# Phase 2 / Task 2 — additive recruitment schema

Base revision: 5948092109658efb6052deb3f24548b176c9399d (main).

## Apply and validate on a development database

Back up the development database and commit or stash local changes before applying the patch.
Run `php artisan migrate`, `php artisan test --filter=RecruitmentArchitectureTest`,
and the existing `php artisan test` suite. Do not run migrate:fresh on existing data.
The included tests have not been executed: the patch preparation environment lacked PHP/Composer.

## Decisions

- Users remain identities; companies are tenants; memberships are unique (company, user)
  rows. Intended roles: owner/admin/recruiter; status: active/invited/suspended.
  Membership roles and statuses must be assigned by trusted, authorized application code;
  the current policies are deliberately unchanged. A membership is not itself proof of access
  until policies check active membership and role.
- Candidate profile is optional and unique per user. Name, phone, avatar and bio stay on users.
- Skills and categories are reusable catalogues identified by unique slugs.
  Location is country code, region, and city, using normalized input. An empty region means
  no subdivision is recorded; do not manufacture a region or infer ambiguous cities.
- Resume rows represent immutable versions; storage keys are unique per disk. Upload
  through private storage with content validation and server-generated paths before saving
  metadata. File changes create new rows rather than overwriting existing versions.
  Referenced files must remain available while applications require them. No new upload,
  download or delete endpoint is exposed by this patch.
- Salary values are exact decimal amounts; record ISO 4217 currency and a period
  (hourly/monthly/annually). Employment type (full_time, part_time, contract, internship)
  and work arrangement (onsite, hybrid, remote) are independent. Validate paired currency
  and period, salary min/max ordering, and nonnegative amounts before writing new fields.
  PHP enums and database checks are later tasks. Never aggregate amounts across incompatible
  currencies or periods.
- Explicit restrictive foreign keys protect important company, user, job and resume history.
  Pure candidate skill links cascade on profile deletion. File cleanup requires a storage-aware
  workflow rather than a DB cascade.
- No application status changes or duplicate application constraint yet; those are later ATS
  and Task 6 work.

## Transition boundary

New job/application columns are nullable, and old columns and relationships remain unchanged.
The old controllers continue to use employers, scalar salary, category/location strings,
and cv_path. Existing rows are not backfilled in this task. New company-scoped CRUD is not
enabled: old authorization cannot safely authorize a multi-member company. Do not expose
or switch these new associations to route authorization before a coordinated policy and
data migration. Existing users can create a candidate profile only through trusted code for now.

Task 3: complete supported Eloquent queries and pivot usage; update authorization design
to scope by selected company and active membership. Task 4: backed enums, casts and serialization.
Task 5: query profiling and indexes. Task 6: audit and backfill employer/user associations,
salary/category/location data and legacy resume ownership/metadata; enforce mandatory
company/category/location as business rules allow and duplicate application constraint;
coordinate the controller, policy, request, view and factory cutover before dropping legacy
columns. Enforce resume ownership (the application candidate must own the selected resume)
and uploader membership at the write boundary; consider composite FK enforcement in Task 6.

Rollback is destructive to newly written data. Use only before the new subsystem holds
valuable records, otherwise restore from a tested backup or write a forward migration.