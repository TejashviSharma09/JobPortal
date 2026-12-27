# Phase 6 — Task 7: Administration and analytics

## Rollout

Back up the database and pause HTTP writers and queue/scheduler workers while applying the forward-only migration. Deploy the code and migration together, clear/rebuild cached configuration/routes as appropriate, and restart existing queue workers. No new queue, storage disk, scheduler or billing integration is required.

```sh
php artisan migrate
php artisan optimize:clear
php artisan queue:restart
php artisan test --filter=AdministrationAnalyticsTest
php artisan test
```

Grant a verified platform operator using the existing trusted command (dry run first):
`php artisan users:platform-admin USER_ID`, then repeat with `--apply`.
Platform administration is not company membership.

## Workflows

- Platform admin: `/platform-admin` → companies, job moderation, job reports and audit. Verified users can report publicly visible jobs once each. Resolving a report never automatically hides a job.
- Company verification is manual and not a publication prerequisite. Changing name or website clears verification and invalidates stale verification forms; editing a description does not. Public job details display the verification badge.
- A platform hold is independent of the job lifecycle. It hides public search/related results and denies new applications, edits, approval and duplication; existing applications/interviews stay available to authorized participants. Archived or draft jobs never become published just by releasing a hold. Due scheduled jobs remain held until release and the next scheduler pass, subject to expiry and live approval. The recruiter sees a generic hold indicator, not confidential evidence.
- Activity history combines tenant-scoped audit events with existing application/interview histories; it does not duplicate these histories or reveal note bodies/evaluation contents. Platform-only evidence and reporter identity never appear in tenant activity. Audit inserts share the business transaction, and ordinary model updates/deletes are rejected; database operators still require separate operational controls. No historic events are invented.
- Dashboard retains current all-time counts and introduces 7/30/90-day rolling application cohorts. Each stage counts distinct applications submitted in the window that reached that status in recorded history by calculation time, including archived jobs. Applied is the cohort denominator; hire conversion is hired/submitted, N/A for empty cohorts. Rejected/withdrawn may overlap previously reached stages; stage totals are not additive. Historical data only reflects recorded transitions.
- CSV reports use the existing private disk, queue, retry/cleanup and requester-only live authorization. Existing all-time rows remain; cohort window, submitted and reached-status counts are appended (hire rate can be derived). The cohort is calculated at generation time, not request time. Reports contain aggregates, not personal data. The previous JSON API remains the default; dashboard's report form opts into redirect handling.

No billing or subscriptions added.
