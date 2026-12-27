# Phase 6 — Task 1: Candidate management

Base: main commit `01988db` (Phase 5 Task 6).

## What changed

- Candidate education and work experience: normalized child tables; owner-scoped create, edit and delete. Dates must be non-future, and an end date must not precede the start. A blank end date represents an ongoing entry. Up to 20 records per section; profile/history creation is serialized using the existing user-row lock convention.
- Privacy: all existing and new profiles default to private. The candidate may explicitly opt into recruiter visibility. Only a verified active recruiting member of the company in the route can view an opted-in, verified candidate's professional profile; the view does not expose emails, phone numbers, CVs, saved jobs or application history. Private profiles are excluded from the existing recruiter skill-filter query. Application-specific identity and CV permissions remain unchanged.
- Saved jobs: a user-owned bookmark with a database unique constraint on user/job. Save is idempotent; only publicly visible jobs may be saved. The list is paginated, and unpublished, expired, closed or archived jobs no longer expose listing details. Such bookmarks remain removable.
- Reused existing owner-only candidate profile editing, skill selection, multiple immutable private PDF resumes (including application snapshots), and application status history. The resume cap and immutability are unchanged.
- Candidate search, saved searches, recommendations, alerts and Reverb are deferred to their assigned tasks. No new background infrastructure.

## Apply and verify

From the repository root, after applying the patch:

```bash
php artisan migrate
php artisan test --filter=CandidateManagementTest
php artisan test --filter=RecruitmentEssentialsTest
php artisan test --filter=EloquentRelationshipsTest
php artisan test
```

For production deployments, use the project's existing deployment process and back up the database before migrating. Rolling back this migration deletes the new history and bookmarks and removes the visibility preference.

Manual checks: edit a profile, add/remove education and employment, opt into recruiter visibility then turn it off, save and remove a job, and verify an archived bookmark can be removed without revealing the listing. Confirm a recruiter from a different company cannot use the selected company's URL.

The patch includes feature tests, but PHP/Composer are unavailable in the authoring workspace; execute the migration and tests in the local Laravel environment before merging.
