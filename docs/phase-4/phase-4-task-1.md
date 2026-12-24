# Phase 4 / Task 1 — Recruitment essentials plus Phase 3 RBAC repair

Base main: 135bdbd6467d6b966485308f60dfc71319f0cc69.

## Important fix before deployment

CompanyPolicy::hasActiveRole() returned a query builder as the right-hand operand
of a boolean expression. Verified users could pass company policy checks without
matching a membership. Terminate the query with exists() and run the existing
TenantRbacTest role/status matrix plus the new direct nonmember regression.
Review access logs for any deployment of the broken version. Do not assume
exposure occurred merely because the code was vulnerable.

## Candidate

Verified accounts edit their own CandidateProfile, selecting up to 50 skills
and a structured location from existing catalogues. The form shows the first
100 catalogue entries plus current selections; searchable catalogues and new
skill administration are deferred. The user row lock serializes profile
creation/edit and resume metadata creation, retaining the one-profile constraint.
No client-supplied user ID, path, disk, hash or membership data is trusted.

Upload PDF (2 MB limit; content-type and extension validation), store privately
under resumes/users/{userId}/{uuid}.pdf, then record validated server-generated
metadata, size and SHA-256. A maximum of 20 saved resumes per candidate keeps
MVP storage and the selection list bounded. Existing metadata is not deleted
or automatically rewritten. Saved resumes are immutable in this task; only
the verified owner can download the original through an authorized attachment
response. A recruiter downloads only the independent CV associated with an
application through the existing company-scoped endpoint. Files outside the
new private owner-specific path convention fail closed; legacy metadata-only
fixtures are not downloadable. Real PDF malware scanning and lifecycle/retention
administration are later work.

The apply form supports exactly one source: the existing fresh PDF upload or
an owned, available saved resume. The saved resume is copied to a unique
application CV path and associated by resume_id. This preserves the saved
original if legacy application deletion removes the snapshot. A failed insert
compensates the snapshot; a failed resume insert compensates its upload.
Storage is not performed under SQL locks. Cleanup errors are reported, not
silently treated as success; reconciliation and durable application withdrawal
are Task 3. Process crashes or uncertain database commit outcomes cannot be
made atomic with filesystem writes by this patch. No slow file copy is inside
a SQL lock, and no job status or application transaction changes are introduced.

## Company / membership management

Company profile edits are limited to active verified owners/admins of that
company. Name, website (HTTP/HTTPS only) and description are mutable; slug,
ownership links and platform flags are untouched.

Existing verified accounts may be provisioned by exact email after trusted
offline identity and access approval. The explicit confirmation is required.
No invite email or self-service join. A target already present is not silently
reactivated; update its membership instead. Membership rows are suspended
rather than removed.

| Actor | Manage company profile | Manage admins | Manage recruiters/viewers |
| --- | --- | --- | --- |
| Active verified owner | Yes | Yes | Yes |
| Active verified admin | Yes | No | Yes |
| Active recruiter/viewer, candidate or platform admin alone | No | No | No |

Owner assignment/transfer, suspending or demoting any owner, modifying one's own
membership, and granting a role above one's permission are all denied; the last
owner cannot be removed by this workflow. Existing ownerless or invalid legacy
companies must be reconciled by the trusted operator; never auto-promote users.
Provision/update locks the company first and re-authorizes using current rows.
Target membership lookup is company-scoped. The pair uniqueness constraint
remains authoritative. These membership operations serialize their own writes;
in-flight job/application operations from previous phases do not yet share a
company lock, so immediate cancellation of already-authorized requests is not
claimed. Subsequent requests re-check membership. Use the existing trusted
operator procedure for instances with unresolved company mappings.

## Verify

Use a disposable DB, never production. Apply the patch as a whole with git apply
--check first. No new migration or package is introduced; ensure Phase 1–3
migrations and the reviewed company mapping runbook are complete.

```bash
php artisan optimize:clear
php artisan migrate:status
php artisan jobs:audit-integrity
php artisan route:list --except-vendor
php artisan test --filter=TenantRbacTest
php artisan test --filter=RecruitmentEssentialsTest
php artisan test --filter=FileStorageTest
php artisan test --filter=DatabaseIntegrityTest
php artisan test
```

Run tests against SQLite and a separately configured disposable MySQL database.
Manually exercise candidate profile, saved PDF upload/download/selection,
legacy upload, membership provisioning, suspension and cross-company denial
using two independently authenticated browser sessions. Test parallel provisioning
and first profile creation against MySQL. Complete the Phase 3 migration and
regression verification before proceeding to Task 2.

Delivery verification: every retrieved baseline file matched its Git tree blob
hash; git diff --check and clean-base patch application checked. PHP/Composer and
MySQL are unavailable in the authoring workspace; PHP lint, Laravel tests and
real DB concurrency have not been executed. No GitHub or production data changed.