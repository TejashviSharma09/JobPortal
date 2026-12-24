# Phase 5 Task 1 — Committed events and notifications

Base main: 6857586622de6c2a318ce23424a081186410f145.
Phase 4 entry-gate runtime results remain pending in this review environment.

## Events

| Event | Explicit source |
| --- | --- |
| JobPublished | JobLifecycle::publish |
| JobClosed | JobLifecycle::close; active publication retired by archive/legacy restore |
| ApplicationSubmitted | SubmitJobApplication, after saving application/history and claiming CV |
| ApplicationStatusChanged | TransitionApplicationStatus and WithdrawJobApplication, after history write |

Events carry scalar IDs and transition metadata, not models, contact details,
CVs, salaries, tokens, or file paths. A company ID can be null for a historical
unresolved job; recruiter notification fails closed. Expiry is distinct from
closure; Task 6 will handle scheduled expiry. Initial applied state is described
by ApplicationSubmitted, not a redundant status-changed event.

CommittedEvents registers an explicit DB::afterCommit callback on the same
default database connection used by all four Actions. It waits for the outermost
transaction and Laravel discards callbacks on rollback. No external side effect
runs while business row locks are held. Callback errors are isolated from
committed business results; sanitized failure logs contain only event and
exception class. This is best-effort dispatch, not an atomic outbox: a process
failure after commit can lose the event. Task 2 adds retry-safe delivery and
queue handling; the Phase 7 outbox closes the database-to-dispatch gap.

## Listener and notification

Laravel's default listener discovery scans app/Listeners; no manual duplicate
registration. NotifyApplicationSubmitted is intentionally synchronous and stores
candidate confirmation and recruiter notifications using the database channel.
Only the verified application owner and currently authorized recruiting members
of the resolved job company receive notifications. Reload the job, application,
membership and recipient rather than trusting a model snapshot or request ID.
Recipient failures are isolated; no notification includes CV or candidate
contact/salary data. Database notification records are persisted but no
notification inbox is added in Task 1. Future inbox/link rendering must scope
by authenticated recipient and recheck current job/company permissions; old
notifications do not grant access. Mail delivery moves to Task 2 along with the
database queue, so this task never emits actual email or logs email addresses.

## Concepts demonstrated

- Event: immutable description of a business fact. Listener: reacts to it.
- Synchronous listener: runs in the dispatcher process; here only after commit.
- Queued listener: implement ShouldQueue; actual delivery happens in a worker
  when a non-sync queue is configured. Configure after-commit dispatch explicitly;
  queued listener after-commit semantics do not automatically protect sync listeners.
- Discovery: type-hinted handle methods; confirm with event:list. Clear and
  rebuild any existing event cache during deployment.
- Subscriber: groups multiple event handlers and registers them together; not
  necessary yet, revisit when there are multiple related handlers (e.g. caching).
- Model observer: useful for model-local concerns (see existing User updating
  callback that clears verification on email change). An observer can opt into
  after-commit handling; regular query-builder bulk updates bypass Eloquent
  model events. Do not replace explicit domain transitions with observers.

## Run locally (disposable database only)

Apply the patch on the base commit, confirm the Phase 4 entry gate, and run:

    php artisan migrate
    php artisan event:clear
    php artisan event:list
    php artisan test --filter=RecruitmentDomainEventsTest
    php artisan test

Check event:list shows NotifyApplicationSubmitted exactly once for
ApplicationSubmitted. The new feature suite uses DatabaseMigrations, rather than
RefreshDatabase's wrapping transaction, to exercise real commit callbacks. Do
not point it at real data. Repeat using a separate disposable MySQL feature
schema and the Phase 4 gate runbook. Verify notifications in a development
database (e.g. User::find(id)->notifications) after a successful test application.
No queue worker is required at this step.

## Verification

Patch generated from pinned GitHub file contents. No PHP, Composer or MySQL
runtime present; feature, migration and integration checks remain unexecuted.
The new tests cover committed transitions, outer rollback, duplicate/unauthorized
operations, cross-company and inactive members, CV compensation and subscriber
failure isolation. No repository writes were made.
