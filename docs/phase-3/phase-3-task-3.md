# Phase 3 Task 3 — Essential RBAC and tenant regression

Baseline: main at 2f480f19f984eb133b962c3cfac1050540ded1ef (Task 2).
This change is additive: no removal of compatibility columns or candidate data.

## Authorization matrix

| Capability | Verified candidate | Active recruiter | Active company admin | Active owner | Verified platform admin alone |
|---|---|---|---|---|---|
| Public catalogue / own applications | Yes | Yes | Yes | Yes | Yes |
| Create a separate company as owner | Yes | Yes | Yes | Yes | Yes |
| Company job CRUD, restore, applicant reads, CV download | No | Own company | Own company | Own company | No |
| Manage ordinary recruiters (future workflow gate) | No | No | Own company | Own company | No |
| Ownership administration (future workflow gate) | No | No | No | Own company | No |
| Platform-wide aggregate overview | No | No | No | No | Yes |

Roles are additive, not mutually exclusive. Viewer, invited, suspended and
unverified memberships do not confer recruitment access. Candidate remains a
verified user acting on their own application; no user-controlled global role.
The public catalogue is intentionally public for resolved non-archived jobs.
Applications to archived jobs remain available to their applicant and authorized
recruiters. Unresolved job details are withheld even in candidate history;
the candidate retains their own application and cancellation capability.

Company role/status is read from membership records on each authorization.
Company ID in a request is never evidence of authorization. Job creator IDs
remain historical attribution, not edit rights. Platform admin does not bypass
policies, read private CVs, or automatically become a company member. Company
admin/owner management gates are boundaries for Phase 4, not implemented
membership workflows. Future management endpoints must also authorize target
role and prevent self-promotion, granting owner/admin by ordinary recruiters,
or removing the last owner. There is no membership mutation HTTP endpoint now.

## Platform administrator

Migration defaults every existing/new account to non-admin. The flag is not
mass assignable. Only a trusted operator with shell/database access can grant
or revoke it, after verifying the account and exact user ID. No public role
assignment or admin-registration form is introduced.

```bash
php artisan users:platform-admin 42
php artisan users:platform-admin 42 --apply
php artisan users:platform-admin 42 --revoke --apply
```

CLI logs grant/revoke and target user ID in configured Laravel logs. The
protected /platform-admin page exposes only aggregate registered user and
company counts, no private tenant records. A verified platform admin who
separately has active company membership can recruit only within that company.
Dedicated operational audit trails, membership invitation/transfer lifecycle,
fine-grained ATS permissions and in-flight concurrency coordination with
future membership mutations are outside this task.

## Regression and deployment checks

Restore the missing arithmetic operators found in committed main; the
ownership migration must accurately fail on unresolved employers, the
integrity audit must accumulate counts, and earlier tests must parse and
terminate. Recheck all Phase 1–3 tests rather than skipping failing tests.

Use a disposable database for tests, never production. Apply the patch as a
whole (do not copy diff lines by hand), install the migration before serving
the new application, and reconcile legacy data using the Task 2 runbook.

```bash
php artisan migrate
php artisan route:list --except-vendor
php artisan test --filter=TenantRbacTest
php artisan test --filter=IdentityBaselineTest
php artisan test --filter=CompanyOwnershipMigrationTest
php artisan test --filter=QueryEngineeringTest
php artisan test
```

Run the full suite on SQLite and disposable MySQL, then verify previously
mapped jobs, remaining mapping conflicts and private storage against a staging
clone. A verified owner, admin and recruiter in company A and recruiter in B
must be able to operate independently; foreign job endpoints and CV links
must deny access; account/role spoofing must not grant privileges. Validate
platform grant, dry run and revoke through CLI.

The preparation environment has no PHP/Composer/MySQL. Only source-level
review, whitespace and clean patch application verification are available;
test execution and real-data reconciliation are required before marking Phase 3
complete. No GitHub branch or production database was modified.