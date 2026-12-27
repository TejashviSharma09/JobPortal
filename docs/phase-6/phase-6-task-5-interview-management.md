# Phase 6 Task 5 — Interview management

Base: main `96eb6b3` (Phase 6 Task 4). Uses existing company membership authorization, ATS status history, shared transaction locks, Phase 5 scheduler, notifications queue, database notification delivery, and coordination store. No new infrastructure or billing.

## Workflow

- Shortlisted applications can be booked by an active recruiter, who becomes the assigned interviewer. A booking changes the ATS state to Interview scheduled in the same transaction as its appointment and interview history. The old manual status endpoint cannot create this milestone anymore.
- One scheduled appointment per application; complete or cancel it before booking another round. Completing an appointment requires the assigned interviewer to submit a 1–5 rating and role-relevant feedback after the scheduled end. Feedback is private to authorized recruitment members and is immutable once submitted.
- Reschedule with the current revision; the assigned interviewer stays the same. Cancel with a candidate-visible reason; the application returns to Shortlisted. The team can cancel/rebook when the original interviewer loses authorization. Rejection (including bulk) and candidate withdrawal cancel active appointments atomically. Archive requires all scheduled appointments to be completed/cancelled first. Closing/expiry do not disrupt ongoing recruitment.
- An offer requires at least one completed interview and no active appointment. Legacy manual Interview scheduled rows from Task 4 have no appointment; book a real appointment to use the new workflow or reject/withdraw normally. Existing offers, terminal states and histories are unchanged.
- Interview histories append schedule/reschedule/cancel/complete actions with actor, revision, timestamp and time window. Candidate pages show appointments and cancellation reasons but not internal feedback or actor history. All pages and mutation endpoints authorize the application; a recruiter cannot manage their own candidate application. Personal interview listing shows candidate appointments and assignments in companies with live recruiting membership.

## Timezones and availability

Input a local timestamp with explicit offset, e.g. `2027-01-15T10:30+05:30` with `Asia/Kolkata`. Validate the offset against the IANA timezone on the date (reject DST gaps and invalid dates; explicit offset disambiguates folds). Store UTC times and original timezone. Duration is 15–180 minutes, start must be in the future within one year. Meeting address/link is candidate-visible plain text.

Check availability first or schedule directly. The action checks both participants' scheduled interviews across companies and roles (candidate or interviewer), using half-open intervals; adjacent slots are allowed. JobPortal does not know external calendars, work hours or personal availability: confirm externally when necessary. Only a generic conflict result is returned. Availability checks do not reserve a slot. The final write locks company → job → application → participating user rows in ID order and performs current locking reads before saving, with deadlock retries. SQLite tests do not prove MySQL concurrent behavior; exercise overlapping requests on MySQL before production.

## Queued reminders

`interviews:dispatch-reminders` runs every minute when the existing `RECRUITMENT_SCHEDULER_ENABLED=true` flag is set. It scans due, future, scheduled interviews in chunks and dispatches scalar-ID/revision jobs to the existing `notifications` queue. Reminder is due 24 hours before start (next successful tick for appointments booked within 24 hours). No long-delay jobs or extra queue tables. The job uses the Phase 5 shared unique-job coordination store, retry/backoff, stable UUID database notification keys and atomic notification inserts/delivery marker. Rescheduling resets reminder due/marker and increments revision; old jobs no-op. Cancelled/started appointments, stale revisions, and revoked recipients do not receive reminders. If only one recipient remains authorized, only that recipient is notified. Scheduler scans again until the start if queue delivery fails. Delivery is in-app, visible in My Interviews for the current revision; no email/SMS or external calendar integration in this task. Notification data does not contain meeting details or feedback.

## Verification

```bash
php artisan migrate
php artisan schedule:list
php artisan interviews:dispatch-reminders
php artisan test --filter=InterviewManagementTest
php artisan test --filter=CompleteAtsTest
php artisan test
```

Use existing Phase 5 cron, database worker or Redis/Horizon with the notifications queue. Ten new feature tests cover UTC/DST, availability, cross-company/role conflicts, rescheduling and revision, ATS gates, feedback privacy, authorization, automatic cancellations, reminder dispatch/replay/revocation, and rollback. Updated the Task 4 end-to-end workflow to book and complete an interview rather than marking a manual state.

Migration is forward-only to preserve appointment and history data. PHP/Composer are unavailable in the authoring workspace; run the full suite locally. Reverb is next, after interview workflows, with channel authorization tests.
