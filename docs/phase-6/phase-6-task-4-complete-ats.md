# Phase 6 Task 4 — Complete Applicant Tracking System

Base: main commit `fc0ae35` (Phase 6 Task 3). The existing application submission, candidate withdrawal, history table, tenant scopes, cache invalidation and Phase 5 post-commit event mechanism are retained.

## State transitions

| Current | Recruiter can move to | Candidate can withdraw |
|---|---|---|
| Applied | Under review, Rejected | Yes |
| Under review | Shortlisted, Rejected | Yes |
| Shortlisted | Interview scheduled, Rejected | Yes |
| Interview scheduled | Offer extended, Rejected | Yes |
| Offer extended | Hired, Rejected | Yes |
| Hired, Rejected, Withdrawn | None | No |

No skipping, reopening or recruiter-triggered withdrawal. Existing history remains the source of truth for application transitions, including actor, source and timestamp. Every successful transition emits the existing ApplicationStatusChanged event after commit. The interview state is a **manual milestone for an externally arranged interview** in this task, not a calendar appointment; Task 5 will integrate actual scheduling. Offering and hiring are individual decisions.

## Recruiter review and bulk triage

- Review page: paginated internal notes, scorecards and actor-attributed status history.
- Notes are append-only; corrections are new notes. Scorecards have three 1–5 scores, recommendation, optional evidence summary and one record per reviewer per application. A revision check prevents stale overwrites. Scorecards retain the latest revision, not every historical edit; the broader audit-log scope remains Task 7. No automated ranking or hiring decisions.
- Active recruiting company membership and verified email are checked on every request; even a recruiting member cannot review or change their own application. Candidates see their own status history, not internal notes or scorecards. Archived jobs and terminal applications have read-only recruiter reviews. Private review responses are not cacheable.
- Bulk status updates affect one job and 1–50 explicitly selected applications, with current expected status per record and affirmative confirmation. Only Under review, Shortlisted and Rejected are supported as bulk targets. The entire batch succeeds or rolls back; no partial transitions, histories or emitted events.
- Mutations lock company, job, application(s) in ID order and the actor, recheck authorization and validate state inside the transaction. Existing membership changes acquire the same company lock. This prevents concurrent review/withdrawal or membership changes from silently overwriting decisions.
- Existing dashboard counts and CSV reports include all expanded enum states. A prior-release cached count missing new statuses is normalized to zero. No new queue infrastructure, broadcasting or interview reminders are introduced here.

## Verification

```bash
php artisan migrate
php artisan test --filter=CompleteAtsTest
php artisan test --filter=MinimalAtsTest
php artisan test --filter=RecruitmentDomainEventsTest
php artisan test
```

Eight new feature tests cover legal/illegal transitions, withdrawal, actor history, private notes, scorecard revision checks, role and tenant isolation, terminal and archived rules, bulk validation, after-commit events and rollback on a simulated write failure. They are designed for the existing SQLite testing setup; deployment should also verify lock behavior on MySQL.

The migration adds two review tables and is forward-only because the previous enum cannot read the new statuses. Existing VARCHAR(20) status columns need no rewrite. Back up first and deploy compatible code to all processes before using the new states. PHP and Composer were unavailable in the authoring environment: the patch was checked against main, but runtime tests must be executed locally before merging.
