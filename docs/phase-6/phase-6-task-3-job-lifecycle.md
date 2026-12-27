# Phase 6 Task 3 — Complete job lifecycle

Base: main commit `5a4125b` (Phase 6 Task 2). Existing publication, expiry, archive/restore, company ownership, application snapshot and cache behaviour is retained.

## State transitions

| From | Action | To | Actor |
|---|---|---|---|
| Draft / Rejected | Submit | Pending approval | Active recruiting member |
| Pending approval | Reject with reason | Rejected | Active owner/admin |
| Pending approval | Withdraw | Draft | Active recruiting member |
| Draft / Pending approval | Approve/publish | Published | Active owner/admin |
| Draft / Pending approval | Approve/schedule | Scheduled | Active owner/admin |
| Scheduled | Cancel | Draft | Active owner/admin |
| Scheduled | Due and approved | Published | System scheduler |
| Scheduled | Due, approver no longer authorized | Pending approval | System scheduler |
| Scheduled | Due, expiry already passed | Expired (never public) | System scheduler |
| Published | Close | Closed | Active recruiting member |
| Published | Expiry | Expired | Existing system command |
| Any tenant-resolved job | Duplicate | New Draft | Active recruiting member |

Draft-to-published is retained for owners/admins as privileged direct approval; regular recruiters must submit. Pending/scheduled content is immutable. Rejected content can be edited and resubmitted. For existing published listings, only owners/admins can edit, and still only when there are no applications. Closed/expired listings are duplicated rather than reopened.

Approval, rejection, withdrawal and scheduled cancellation require the current review token when applicable; new submissions/schedules rotate it. This prevents stale approvals or cancellation of a replacement schedule. The review fields record the current workflow cycle (full historical platform audit logs are Task 7). Company and job locks serialize approval decisions; due publication revalidates the approver's live membership and verified email. Archived pending/scheduled jobs return to draft, and restored published jobs remain closed/expired. Duplicates use allowlisted catalogue fields (including existing structured compensation), new creator, no legacy employer link, application data or lifecycle metadata. They never publish automatically.

## Scheduling

`jobs:publish-due` uses the existing Phase 5 shared scheduler coordination, one-server and overlap controls. No new queue or worker infrastructure is introduced. When `RECRUITMENT_SCHEDULER_ENABLED=true`, it runs every minute. Publication happens on the first successful scheduler tick at or after the UTC schedule time, not before; it is not guaranteed to the second. Scheduled listings remain non-public even if the scheduler is down. If the deadline has passed when the worker runs, the job becomes expired without publication. Unresolved tenant records are skipped (remain hidden); use the existing integrity audit to investigate. Post-commit publication/expiry events reuse existing cache invalidation. Set the normal cron/scheduler and deploy new code to all runtime processes before enabling the new flow.

## Verification

```bash
php artisan migrate
php artisan schedule:list
php artisan jobs:publish-due
php artisan test --filter=JobApprovalLifecycleTest
php artisan test --filter=JobLifecycleTest
php artisan test --filter=RecruitmentSchedulingTest
php artisan test
```

The migration is forward-only because earlier code cannot interpret the added states. Back up before deployment and plan a forward repair or reviewed backup restore in case of rollback. Seven new feature tests cover permissions, pending visibility, stale review forms, scheduled publication, replay, post-commit events, cancelled and expired schedules, duplicate job isolation, and restoration. PHP/Composer are unavailable in the authoring workspace, so run the tests on your local Laravel installation before merging.
