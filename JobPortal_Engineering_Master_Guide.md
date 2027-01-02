# JobPortal — Full-Stack Engineering Master Guide
## From Laravel/Blade to React, Next.js and AIEngine | 4–5 YOE capability track

**Prepared:** 28 December 2026  
**Repository:** [TejashviSharma09/JobPortal](https://github.com/TejashviSharma09/JobPortal)  
**Reviewed main head:** `294b27f71ea1cd3a38ed90a18acd54bf5dae3592` (NextJS phase tasks 2–10), tree `6d96400a3d87f8206c4b3d29db45a2bf0c783fec`  
**AI service:** [TejashviSharma09/AIEngine](https://github.com/TejashviSharma09/AIEngine) — implementation in progress; GitHub reported an empty repository during this review, although roadmap/foundation patches were already being prepared.

This is a study manual, implementation map and interview-preparation reference. It explains what the system does, why particular technologies and patterns were selected, where to read the implementation, how the pieces communicate, and how to prove competence independently. It is **not** a new implementation patch, production certification or a claim that every roadmap task is finished.

---

## Contents

- [0. How to use this guide and status snapshot](#0-how-to-use-this-guide)
- [Part I — Product and architecture](#part-i--product-and-architecture)
- [Part II — Backend engineering, Phases 1–10](#part-ii--backend-engineering-phase-by-phase)
- [Part III — Blade](#part-iii--blade-first-full-product-interface)
- [Part IV — React + TypeScript](#part-iv--react--typescript-spa-18-task-curriculum)
- [Part V — Next.js](#part-v--nextjs-app-router-tasks-110)
- [Part VI — AIEngine integration](#part-vi--aiengine-integration-separate-repository-work-underway)
- [Part VII — End-to-end scenarios](#part-vii--end-to-end-scenarios-to-master)
- [Part VIII — Competency matrix and interview preparation](#part-viii--competency-matrix-45-yoe-learning-plan-and-interview-preparation)
- [Appendix A — Sources and study references](#appendix-a--source-and-study-references)

## 0. How to use this guide

1. Read the architectural overview and follow one real business flow end to end.
2. For each phase, read the identified routes, action/service, model, migration and tests. Draw the flow yourself.
3. Reimplement one small feature without AI assistance; explain why it is correct under failure and concurrency.
4. Run positive and negative tests; measure changes rather than claiming performance improvements.
5. Keep a short engineering log: problem, design alternatives, decision, implementation, evidence and remaining risk.
6. Repeat with Blade, React and Next.js. The UI changes; the domain rules must not.

### Status legend and evidence

- **In main:** corresponding source paths/features were observed in the repository tree or inspected files. This does not mean the functionality has been fully exercised.
- **Patch:** a separately generated patch or design document exists; important files were not present in the reviewed tree. Apply/reconcile it deliberately, not blindly.
- **Planned:** curriculum/design target; no complete implementation was verified.
- **Verify:** run the relevant tests, integrations and staging acceptance gates. This turn performed a static source/document review, not a test run or deployment.

| Track | State at review | Primary evidence / remaining work |
|---|---|---|
| 1–4: security, DB, identity, MVP | In main | Models, migration history, actions, policies, feature tests; verify original gaps and real MySQL races |
| 5: async/cache | In main | Events, jobs, listeners, Horizon, Redis configuration and scheduler; confirm actual workers |
| 6: complete product | In main | Candidate, company, ATS, interview, discovery, moderation, reports, localization and realtime paths |
| 7: architecture/concurrency | Partial in main + planned depth | Existing actions, services, locks, transactions and API idempotency; distinct full curriculum/outbox/parallel suite not established |
| 8: APIs/integrations | In main, configuration-dependent | Sanctum, Passport, Socialite, 2FA, search, webhooks, calendar, four payment choices, AJAX, Maps and reviews; private cloud storage and contracts/runtime gates remain |
| 9: testing | Existing PHPUnit tests in main; Task 1 additional patch | Pest/expanded backend tests patch not visible; full cross-stack reliability gate remains |
| 10A: VPS/DevOps | Tasks 1–2 in main; Tasks 3–10 patch | Docker/Compose docs present; root staging Compose/Nginx/CD/backup scripts in separate patch, not in reviewed tree |
| 10B: AWS | Planned | Extend proven staging deployment; no verified AWS deployment |
| Blade | In main | Broadest backend-facing interface, including specialist account/integration screens |
| React | Core and expanded workflows in main; exit patch pending reconciliation | CSR SPA and CI/staging paths exist; SEO backend controller/services and exit workflow not in tree |
| Next.js | Tasks 1–10 source/docs present | New App Router/BFF/workflow files exist; verify root shared-contract source, Next CI/tests and independent Docker build against task documentation (not all advertised files appear in inventory) |
| AIEngine | In progress | Library roadmap/foundation patches; implementation and end-to-end cross-repo integration not yet verified |

**Important:** the master roadmap was created before several later changes: payment promotion was originally deferred and then deliberately added in Phase 8; the later React/Next.js work expands the project beyond the original ten backend phases. This guide uses the newer decisions and identifies open gates instead of marking all work complete.

---

# Part I — Product and architecture

## 1. What are we building?

JobPortal is a multi-tenant recruitment SaaS and applicant tracking system (ATS), not merely a CRUD job board. The four principal actors are:

| Actor | Capabilities |
|---|---|
| Guest | Discover published jobs, filter/search, inspect job and public company pages |
| Candidate | Register, verify account, build profile, manage skills, experience and resumes, save jobs/searches, apply, view/withdraw applications, see interview updates and notifications |
| Recruiter | Work in authorized companies, draft/manage jobs, review applicants, change ATS stages, keep evaluation records, schedule interviews, produce reports |
| Company owner/admin | Manage company profile/members/invitations, verify company-level permissions, purchase job promotion, review payment history |
| Platform administrator | Cross-company moderation, verification, reported jobs, audit and operations; not automatically allowed to buy on behalf of a tenant |

A single user can belong to more than one company. Company membership includes its own role and active status. Never assume that logging in, knowing a company ID or being an employer grants access to every company.

**Core product lifecycle:** discover a job → apply with a private resume snapshot → recruiter triages → interview → offer/hire or rejection/withdrawal → historical records, audit, notifications and analytics.

## 2. Technology and boundaries

| Layer | Technology | Responsibility |
|---|---|---|
| Server application | PHP 8.2+, Laravel 12 | Business logic, authorization, transactions, HTTP/API contracts |
| Authoritative DB | MySQL for production/concurrency practice; SQLite commonly used in tests/local baseline | Records, foreign keys, durable state and constraints |
| Blade | Blade components, Tailwind, Alpine.js, Vite, JavaScript | Server-rendered forms and workflows |
| React | React 19, TypeScript, Vite, React Router, Tailwind | Standalone client-rendered frontend |
| Next.js | Next 16.5.3, App Router, React, TypeScript | Public SSR/RSC and independent authenticated UI with BFF |
| Asynchronous | Laravel queues, Redis, Horizon, scheduler | Notifications, reports, alerts, payment/calendar/webhook recovery |
| Realtime | Reverb, Echo, private channels | Authorized refresh hints, not authoritative state |
| Search | SQL, Scout, Meilisearch integration | Keyword/full-text discovery; DB retains authority |
| Integrations | OAuth, REST, payment adapters, Google APIs | Controlled access to third-party services |
| Infra | Docker, Compose, Nginx/PHP-FPM target, CI/CD, VPS | Repeatable builds, deployment, isolation, backup |
| AI extension | FastAPI, Python, Pydantic, PostgreSQL, Redis, Qdrant, provider adapters | AI generation/retrieval/execution, not ownership of recruitment data |

```mermaid
flowchart LR
  Browser --> Blade[Blade HTML]
  Browser --> React[React SPA]
  Browser --> Next[Next App Router]
  Next --> BFF[Next BFF / server fetch]
  Blade --> Laravel[Laravel routes / controllers]
  React --> Laravel
  BFF --> Laravel
  Laravel --> Policy[Policies / FormRequests]
  Policy --> Domain[Actions / services]
  Domain --> DB[(MySQL)]
  Domain --> Private[(Private documents)]
  Domain --> Queue[Queues / Redis / Horizon]
  Queue --> External[Mail / Calendar / webhooks / payments]
  Queue --> Reverb[Reverb private refresh]
  Reverb --> Browser
  Domain --> Search[Scout / Meilisearch]
  Domain -. planned AI gateway .-> AI[AIEngine / FastAPI]
  AI --> Pg[(PostgreSQL)]
  AI --> Vector[(Qdrant)]
  AI --> LLM[DeepSeek / optional OpenAI]
```

Laravel should remain a modular monolith. Frontends consume its contracts; they do not write the database or implement parallel authorization and payment rules. AIEngine is a separate service because Python's AI ecosystem and execution lifecycle differ from the core recruitment domain—not because splitting everything into microservices is desirable.

## 3. Codebase navigation

| Location | What to look for |
|---|---|
| `routes/web.php` | Blade routes, auth, candidate/recruiter/admin actions, payment/account flows |
| `routes/api.php` | Public v1 API, Sanctum, partner OAuth, webhook routes, first-party SPA API |
| `routes/console.php`, `routes/channels.php`, `routes/oauth.php` | Scheduled commands, realtime channel authorization, OAuth |
| `app/Http/Controllers`, `app/Http/Requests`, `app/Http/Middleware` | HTTP entry, validation, session/security, locale |
| `app/Actions` | Concrete domain operations: submit/withdraw, lifecycle, transition, membership, interview, moderation |
| `app/Services` | Cross-cutting operations, private storage, search, caching, integration and audit |
| `app/Models`, `app/Enums`, `app/Policies` | ORM, valid state values, authorization |
| `app/Payments` | Gateway contract, DTOs, adapters, manager, transaction/reconciliation actions |
| `app/Events`, `app/Listeners`, `app/Jobs`, `app/Notifications` | Domain events and background execution |
| `app/Providers`, `config`, `bootstrap/app.php` | Container binding, framework bootstrap, application configuration |
| `database/migrations`, `database/factories`, `database/seeders` | Versioned schema and repeatable test data |
| `resources/views`, `resources/js` | Blade UI, component system, Vite entries and page-level enhancements |
| `frontend/react/src` | Feature modules, router, typed API, state, layouts, workflow components |
| `frontend/next/src/app`, `src/lib`, `src/features` | App Router pages/layouts; server fetch, BFF, workflow islands |
| `tests/Feature`, `tests/Support` | Business invariants, security, concurrency probes |
| `docs/phase-*` | Original implementation notes; read relevant phase before modifying code |

## 4. Conceptual relational model

```mermaid
erDiagram
  USER ||--o{ COMPANY_MEMBERSHIP : participates
  COMPANY ||--o{ COMPANY_MEMBERSHIP : has
  COMPANY ||--o{ JOB : owns
  USER ||--o| CANDIDATE_PROFILE : has
  USER ||--o{ RESUME : owns
  CANDIDATE_PROFILE ||--o{ CANDIDATE_EDUCATION : records
  CANDIDATE_PROFILE ||--o{ CANDIDATE_WORK_EXPERIENCE : records
  JOB ||--o{ JOB_APPLICATION : receives
  USER ||--o{ JOB_APPLICATION : submits
  JOB_APPLICATION ||--o{ APPLICATION_STATUS_HISTORY : tracks
  JOB_APPLICATION ||--o{ APPLICATION_NOTE : receives
  JOB_APPLICATION ||--o{ INTERVIEW : schedules
  COMPANY ||--o{ COMPANY_INVITATION : issues
  JOB ||--o{ PAYMENT_ORDER : promoted_by
```

The diagram is conceptual, not an exact migration dump. Other entities include skills and their pivots, categories, locations, evaluations, interview history, job reports, audit entries, saved jobs/searches, reports and provider connections. Legacy `Employer` ownership remains for compatibility in parts of the schema; authoritative tenant membership is the target boundary.

**Invariants worth memorizing:**
- One active business application record per candidate/job pair (withdrawal retains history); unique database constraint provides the final guarantee.
- Only public, published, unexpired, non-deleted, non-held jobs can appear in public discovery.
- A recruiter may only access an applicant or CV through an authorized company relationship.
- Status/history changes happen together. A browser event cannot authorize a transition.
- Source CVs/documents are private; application CVs represent a snapshot of what was submitted.
- Payment grant is created only after independently verified settlement, once per order/transaction.

---

# Part II — Backend engineering, phase by phase

## Phase 1 — Security and code quality

**Objective:** establish a reliable baseline before extending functionality.

| Task | Functionality and implementation | Concepts to master / prove |
|---|---|---|
| 1. Audit | Review routes/controllers/models/migrations, security and bugs; identify broken deletion, CV field mismatch, unbounded lists, duplicate application risk | Threat modeling, issue severity, regression baseline, reading an unfamiliar codebase |
| 2. Authorization | Policies and object-level checks for job mutations, application ownership, restore/download; route binding locates a resource but does not authorize it | IDOR/BOLA, Gate, policy, middleware, least privilege, 401 vs 403 vs 404 |
| 3. I/O security | FormRequest rules, validated filters, safe Eloquent bindings, mass-assignment boundary, escaped Blade output, CSRF | Validation vs sanitization vs escaping, SQL injection, XSS, CSRF, overposting |
| 4. Private uploads | Correct CV path, MIME/size validation, private storage and authorized streaming, cleanup on failed persistence | File trust boundary, random path, MIME sniffing, traversal, partial failure, compensation |
| 5. Authentication hardening | Throttle login, regenerate session on login, invalidate logout, auth/guest middleware, secure cookies | Session fixation/hijacking, HttpOnly/Secure/SameSite, password hashing, rate limits |
| 6. Quality/query basics | Pagination and query improvements were intentionally the early scope; Pint, stronger static analysis, consistent exceptions and full regression enforcement remain a later quality gate | N+1, bounded responses, formatting vs static analysis, testing |

**Read:** `JobPolicy`, `JobApplicationPolicy`, `ResumePolicy`, `CvDownloadController`, `AuthController`, `tests/Feature/Security/*`, `PaginationTest.php`.

**Exercise:** sign in as candidate A and try candidate B's application/CV URL; test a recruiter from another company; submit unexpected role/company fields; upload a renamed non-PDF. Demonstrate rejection server-side, including API calls without the UI.

## Phase 2 — Database and Eloquent mastery

| Task | Functionality | Concepts / engineering judgement |
|---|---|---|
| 1. DB audit | Review existing schema, column types, foreign keys, deletion semantics and indexes; map legacy employer relationships | Normalization (1NF–3NF), referential integrity, surrogate IDs, cardinality, ERDs |
| 2. Domain data | Companies/memberships, candidate profiles/resumes/skills, category/location catalogs, structured salary and employment attributes | Pivot metadata, many-to-many, currency and period, nullable migration compatibility |
| 3. Relationships | User/job/application/company navigation, through relationships, pivot and legitimate polymorphism; aggregations and eager loading | hasOne, hasMany, belongsTo, belongsToMany, hasManyThrough, morph relations, with/withCount, whereHas |
| 4. Model internals | Model hydration, casts, enums, accessors/mutators, scopes, soft delete/restore, dirty tracking and events | active record, original vs changed values, hidden/fillable, bulk update bypasses model events |
| 5. Query engineering | Filtered paginated catalog, counts, joins/subqueries, volume seed and profiling, indexes | Query Builder vs Eloquent, Collections/LazyCollections, chunkById/cursor, EXPLAIN, offset vs keyset, composite index selectivity |
| 6. Integrity and migrations | Unique application pair and membership, foreign-key policy, legacy cleanup/backfills, factories/seeders and integration cases | DBA thinking, additive migrations, expand/contract, deduplication, database as final source of integrity |

**Read:** `docs/phase-2/phase-2-task-2.md` through task 6, migrations dated Dec 21–22, `Job`, `JobApplication`, `Company`, `CompanyMembership`, `CandidateProfile`, `Resume`, `QueryEngineeringTest`, `DatabaseIntegrityTest`. CLI commands include `AuditRecruitmentIntegrity`, `ProfileRecruitmentQueries`, `SeedRecruitmentVolume`.

**Why not add an index to every column?** Indexes accelerate a specific read pattern but increase writes/storage. Derive indexes from real WHERE/JOIN/ORDER BY clauses, compare query plans and query counts. Cursor pagination needs stable ordering and a deterministic unique tie-breaker.

**Exercise:** seed synthetic high-volume data, compare one recruiter applicants list before/after eager loading or index changes, record SQL count and EXPLAIN. Never run volume seeding against production.

## Phase 3 — Essential identity and tenant authorization

| Task | Actual workflow | Concepts |
|---|---|---|
| 1. Identity baseline | Register, verify signed email, forgot/reset password, login/logout and session handling; role assigned by trusted server logic | Guards/providers, password broker, signed expiring links, verification, session regeneration |
| 2. Company migration | Map legacy employers to companies, backfill company/creator links, authorize selected company; migrate job CRUD, applicants and CV access | Tenancy, ownership migration, fail-closed lookup, data backfill, compatibility columns |
| 3. RBAC | Candidate/recruiter/owner/admin/platform-admin boundaries, verify membership activity and capability per resource; test unrelated tenants | RBAC + object-level authorization, contextual role, least privilege, deny by default |

**Read:** `CompanyRecruitmentQueries`, `MigrateLegacyCompanyOwnership`, `CompanyPolicy`, `JobPolicy`, `TenantRbacTest`, `CompanyOwnershipMigrationTest`, `IdentityBaselineTest`.

**Request example:** recruiter sends company_id=42. Laravel derives the logged-in user, queries active membership for 42, checks the requested job belongs there, checks role/action permission, then executes a mutation. The React company switcher is a convenience; it is never an authority.

## Phase 4 — Minimum viable recruitment workflows

| Task | Functionality | Implementation and invariants |
|---|---|---|
| 1. Profile/recruiter essentials | Candidate profile edit, authorized resume selection/upload, company profile/membership | `CandidateProfileController`, `ResumeController`, company controllers; validation and policies |
| 2. Job lifecycle | Draft, publish, close, expiry; publication/closure timestamps; public visibility | `JobLifecycle`, `JobStatus`, `PublicJobCatalogue`; explicit transitions rather than arbitrary status update |
| 3. Application | Apply once with expected salary and private CV or saved resume; withdraw without deleting history | `SubmitJobApplication`, `WithdrawJobApplication`; lock job, reauthorize, unique constraint, cleanup, atomic history |
| 4. Minimal ATS | Recruiter review/shortlist/reject; candidate private status history; counts and filters | `TransitionApplicationStatus`, `ApplicationStatusHistory`; invalid transitions rejected; history and mutation in one transaction |
| 5. Entry gate | Candidate applies/withdraws; recruiter publishes/closes and reviews; tenant isolation, duplicate/close-apply race, CV security | `PhaseFiveEntryGateTest`, `tests/Support/mysql-application-race.php`; actual MySQL test required |

### Deep dive: application submission

1. Browser chooses job and uploads PDF or supplies a saved resume ID; expected salary is server-validated.
2. HTTP controller invokes `SubmitJobApplication`; initial policy check, duplicate check and actor-owned resume lookup.
3. Storage writes/snapshots the CV outside the critical DB lock. Application uses its own private path.
4. Begin transaction; re-read job with `lockForUpdate()`; reload actor; enforce current policy and publication/expiry eligibility; recheck existing application and saved resume.
5. Create application, status history and claimed CV reference atomically. Unique (job, user) constraint prevents duplicates even if prechecks race.
6. Register `ApplicationSubmitted` via `CommittedEvents`; success returns only after commit. Cleanup private path if DB fails; reconciliation handles interrupted cleanup.
7. Notifications, cache and realtime proceed via listeners/queued work; candidate sees current authorized status.

**Failure nuance:** DB rollback does not rollback filesystem writes. The cleanup/reconciliation design compensates; after-commit dispatch is not a durable outbox. A process crash between commit and queue publication may lose the notification. Explain this limitation instead of claiming exactly-once processing.

## Phase 5 — Events, jobs, queues, Redis, Horizon, caching and scheduling

| Task | Business functionality | Technical concepts |
|---|---|---|
| 1. Events/listeners | Job published/closed, application submitted/status changed, invitations and realtime hooks | Events communicate facts; listeners react; observers tied to model lifecycle; explicit events preferable for domain transitions; dispatch after commit |
| 2. Jobs/database queue | Candidate confirmation, recruiter notification and private CSV recruitment report | ShouldQueue, Queueable, IDs vs serialized sensitive models, queue:work, attempts/backoff, timeout, failed jobs, retries, batches |
| 3. Redis | Redis queue and cache connections; cut over without dropping backlog; key prefixes and coordination storage | TTL, data structures, persistence/AOF, memory/eviction, separate eviction policies, reconnect and throughput |
| 4. Horizon | Redis worker supervisors, notification/default/report queues, balancing and protected dashboard | Worker concurrency, priorities, metrics, failed jobs, graceful terminate; timeout < retry_after |
| 5. Caching | Public catalog/related jobs/dashboard counts, scoped keys and invalidation after change | Cache-aside, TTL, tag/version keys, stampede locks, stale visibility, measure hit rate |
| 6. Advanced jobs/scheduler | Job publish/expire, reminders/digests, report cleanup, recommendations, search alerts, provider reconciliation | Unique jobs, overlapping mutexes, batching, chains when sequential, scheduled tasks, cron, onOneServer, idempotent handlers |

**Key paths:** `app/Events/CommittedEvents.php`; `NotifyApplicationSubmitted`, `InvalidateRecruitmentCache`, `BroadcastRecruitmentRefresh`; `SendApplicationConfirmation`, `GenerateRecruitmentReport`, `NotifyRecruitmentReportReady`; `RecruitmentNotificationDelivery`, `RecruitmentCache`; `config/horizon.php`, `routes/console.php`.

### What each Laravel async mechanism does

| Mechanism | Correct interpretation |
|---|---|
| Event | A domain fact that happened; not itself necessarily async |
| Listener | Responds to the event, synchronously or queued |
| ShouldQueue | Marker contract instructing Laravel to queue a job/listener |
| Queueable | Trait/framework facilities for specifying connection/queue/delay and related job behaviour; not a guarantee of dedupe |
| ShouldBeUnique | Prevents duplicate enqueue attempts using a unique lock for a defined key/time; not sufficient for DB correctness |
| WithoutOverlapping | Job middleware to control concurrent execution of the same resource; jobs can still be retried |
| Scheduler | Decides when to dispatch/execute; cron invokes it, it is not a worker |
| Horizon | Monitors and manages Redis worker processes; not a replacement for Redis/queue semantics |
| Idempotent consumer | Reprocessing the same business effect does not create another DB grant/status/notification record |

**Operational rules:** use distinct coordination/cache/queue stores as appropriate; queue data should not be evicted by cache pressure. Always choose a retry policy consistent with provider guarantees. A mail provider without idempotency can send duplicate emails if the worker crashes after delivery but before recording success. Avoid slow HTTP calls inside SQL locks.

**Practice:** dispatch a private report, stop a worker during execution, restart/retry, inspect DB state and Horizon. Verify duplicate jobs remain safe; force a rollback and ensure no success notification is emitted.

## Phase 6 — Complete recruitment SaaS

| Task | What the product gains | Relevant code and concepts |
|---|---|---|
| 1. Candidate management | Skills, work/education history, multiple resumes, profile visibility, saved jobs, applications | CandidateProfile, CandidateEducation, CandidateWorkExperience, Resume, SavedJob; privacy-aware query, compound forms and pivots |
| 2. Company and recruiter management | Company profile, authorized recruiter dashboard, invitation lifecycle, membership updates | CompanyInvitation, ManageCompanyInvitations, ManageCompanyMembership; expiring invitations, authorization, invitation acceptance and active membership |
| 3. Job lifecycle completion | Draft/pending approval/rejected/scheduled/published/closed/expired, duplication, restore and moderation | JobStatus, JobLifecycle, DuplicateJob; state machine, scheduled publication, expiration and soft deletes |
| 4. Full ATS | Applied, under review, shortlisted, interview scheduled, offer extended, hired, rejected, withdrawn as curriculum; notes, evaluations, bulk triage, application history | ApplicationStatus enum is source of exact states; ReviewJobApplication, TransitionApplicationStatus, ApplicationNote/Evaluation; state graph, atomic audit, bounded bulk |
| 5. Interviews | Schedule/reschedule/cancel/complete, histories, time zones, conflict detection, reminder and feedback workflows | ManageInterview, InterviewSlot, InterviewRecords; UTC persistence vs displayed zone, overlapping intervals, locks, repeatable reminders |
| 6. Discovery | Salary/skills/experience/locations/work arrangement filters, private candidate discovery, saved searches, alerts, recommendations; Reverb refresh | JobSearchFilters, JobRecommendations, SavedSearch, GenerateJobRecommendations, SendSavedSearchAlert, private routes/channels |
| 7. Administration and analytics | Company verification, job holds/reports/resolution, recruiter counts/conversions, audit trail, CSV reports | ModeratePlatform, AuditTrail, RecruitmentAnalytics, JobReport, RecruitmentReport; aggregate queries, scope, audit actor, CSV export authorization |
| 8. Internationalization | Locale switching/persistence, translated UI and validation, plural forms, date/currency/timezone formatting | SetLocale, Localization, locale route/user preference; locale vs timezone vs currency; content not automatically translated |

**Read docs:** `docs/phase-6/phase-6-task-1-candidate-management.md` through task 8. Inspect matching `CandidateManagementTest`, `CompanyInvitationTest`, `JobApprovalLifecycleTest`, `CompleteAtsTest`, `InterviewManagementTest`, `SearchDiscoveryTest`, `AdministrationAnalyticsTest`, `LocalizationTest`, `RealtimeAuthorizationTest`.

### State transitions are business commands, not generic form fields

A recruiter submits a draft for review; authorized approval may publish or schedule. Expiry and closure must remove visibility immediately according to the DB query even if search index updates lag. A candidate's withdrawal and an ATS status update check the current allowed transition, not a value sent in the UI. Do not let a bulk status action bypass individual authorization or transition rules. When debugging status bugs, inspect enum, action, policy, DB constraints and history together.

### Realtime pipeline

Laravel commits state → event/listener broadcasts a minimal refresh hint to an authorized private user/company channel → Echo receives → client invalidates the relevant Query cache and refetches API. The API checks the current user again. Avoid broadcasting CV contents, notes or private profile data. Reconnect must trigger safe refetch; sockets can miss events and cannot be used as source of truth.

## Phase 7 — Architecture and concurrency mastery (partly demonstrated, deeper curriculum pending)

### 7A. Architecture tasks

| Task | Existing use case or curriculum target | What a 4–5 YOE engineer should explain |
|---|---|---|
| 1. Framework lifecycle | HTTP request → front controller/bootstrap → middleware → route binding → controller → response | Composer autoload, service providers, global vs route middleware, response lifecycle, environment/config caching |
| 2. Service container | Constructor injection in SubmitJobApplication; PaymentServiceProvider binds dependencies | Auto-resolution, interface binding, singleton vs scoped/transient, contextual binding, register/boot, facade proxy vs static call |
| 3. Application architecture | Actions for domain operations, services for reusable boundaries, immutable payment DTOs | Thin controller, total ownership of transactional use case, validation at edge/domain, repository only when abstraction adds value |
| 4. Design patterns | Gateway strategy/adapters, container factory/manager, events/observers, enum state rules | SOLID, dependency inversion, strategy, adapter, factory, observer, state, decorator; avoid pattern-for-pattern's-sake |
| 5. Extensibility | FormRequests, middleware, exceptions, config and provider contracts | Custom validators, Collection/Builder macros where useful, exception mapping, configuration driven features |
| 6. Refactoring | Job lifecycle, application, storage, company membership separated from transport | Preserve behavior, tests first, extract cohesive domain logic, consistent transaction boundaries and explicit ownership |

### 7B. Concurrency tasks

| Task | Failure to solve | Mechanisms / limitations |
|---|---|---|
| 1. Transactions | Partial writes/history, inconsistent data on error | ACID, DB::transaction, nesting/savepoints, isolation levels, deadlocks, bounded retries |
| 2. Races | Two applies, apply vs close, recruiter status conflict, overlapping interviews | Identify TOCTOU; test with independent DB connections/processes, share lock order |
| 3. Locking | Lost updates or simultaneous conflicting state | Pessimistic row locks, optimistic CAS/version, atomic update, Redis lock ownership/expiry; DB unique constraints remain final backstop |
| 4. Idempotency | Retried HTTP/worker or duplicate payment | Scoped key + request hash + persisted response/order, unique indexes and upsert; reject same key/different payload |
| 5. Cross-system consistency | DB+storage, DB+queue, DB+provider crash gaps | Compensation, delayed recovery, transactional outbox design, consumer dedupe/at-least-once, no distributed transaction claim |
| 6. Tests | SQLite tests pass but real MySQL races fail | Parallel integration workers, locking/deadlock test, provider replay and recovery, fault injection |

**Crucial distinction:** the existing code demonstrates transactions, private-file compensation, post-commit events, API idempotency, locking and payment reconciliation. A fully generalized transactional outbox, complete optimistic-locking framework, distributed consistency tests or all Phase 7 deliverables were not verified. Study and implement only where justified.

### Transactional outbox design exercise (proposed)

In the same MySQL transaction as a status change, add an immutable outbox event with event ID, aggregate ID, type/version and safe payload. A dispatcher leases committed records and publishes them. On crash before marking delivered, messages can be repeated; the consumer records event IDs and runs its business effect idempotently. Lease/retry/dead-letter operations must be bounded. An after-commit callback avoids publishing before commit, but is not by itself a durable outbox.

## Phase 8 — Advanced authentication, REST APIs and external integrations

### 8A. Authentication and API authority

| Mechanism | Use in JobPortal | Concepts and limits |
|---|---|---|
| Laravel web/session | Blade and first-party SPA accounts | Password hashing, session regeneration, logout/revocation, middleware and CSRF |
| Two-factor authentication | Account security with authenticator TOTP and recovery codes, recent password confirmation | Enrollment/confirmation, encrypted secret, recovery rotation, rate-limited challenge |
| Sanctum stateful SPA | React/Next use Laravel session cookies and CSRF protection; SPA guards deny unrelated bearer credentials | Stateful domain config, `/sanctum/csrf-cookie`, XSRF header, CORS/credentials, 419 vs 401 |
| Sanctum personal token | Programmatic account API with abilities, revocation | Token storage/hash, expiry, scopes; not browser storage; private SPA routes reject PAT |
| Passport OAuth2 | Third-party partner client support, authorization code/PKCE and client credentials | Client identity vs human identity, scopes, consent, token exchange, refresh, revocation; OAuth authorization is not authentication by itself |
| Socialite | Google/GitHub provider login/signup and linking flows; inspect configured allowlist | OAuth state, callback, verified email/account linking, duplicate account and signup challenge, OIDC identity distinctions |
| Password confirmation | Elevated security/payment operations | Recent-auth window; never bypass through API/alternate frontend |

**Read:** `app/Services/Auth/*`, `EnsureSpaSession`, `EnsureSanctumAccount`, `EnsureCurrentWebSession`, `VerifyPartnerToken`, `PartnerTokenExchange`, `routes/oauth.php`; `AdvancedAuthenticationTest`, `ExternalAuthenticationTest`, `SocialSignupTest`, `ApiHardeningTest`.

### 8B. API/integration tasks

| Task | Implemented or targeted functionality | Concepts and status |
|---|---|---|
| 1. REST architecture | Versioned public jobs/show/search, private account/saved jobs, partner and SPA resources | REST verbs, status codes, consistent API envelope, resource serialization, filters, pagination; inspect `Api/V1` controllers |
| 2. API security | Sanctum session and PAT ability distinctions, scoped partner OAuth, throttles, request validation, save-job idempotency | CORS not auth, CSRF, token expiry, object authorization, request key/fingerprint, minimize DTO fields |
| 3. API docs | `docs/phase-8/phase-8-task-3-api-reference.md` and tests | OpenAPI, Swagger/Postman, versioned contract, examples, contract drift; verify full OpenAPI/collection coverage rather than assume |
| 4. External HTTP | GitHub profile client and external services using server HTTP client | Connect/read timeouts, allowlisted destination, response validation, retries on safe operations, circuit breaking and Http::fake |
| 5. Private storage | Private PDF CV/resume/report operations, protected download | Storage abstraction, least-privilege IAM, S3/presigned short-lived downloads as extension; current local private-storage doc does not establish live S3 |
| 6. Search | SQL/full-text and Scout/Meilisearch public job indexing, resync and authoritative visibility recheck | Inverted index, asynchronous index updates, reindex, stale result removal, ranking |
| 7. Webhooks | Signed incoming partner/payment events, delivery records and outgoing partner retries | Verify raw payload/signature, replay/deduplication, delivery ID, bounded backoff, failed event recovery |
| 8. Recruitment integration | Google Calendar connect/disconnect/sync, partner external data | OAuth authorization, token refresh/encrypted storage, calendar event ID, sync job, timezone and recovery |
| 9. Final payment module | Stripe, PayPal, Razorpay, Razorpay dynamic UPI QR for featured-job purchase | Provider abstraction, settlement verification, transaction integrity, retry-safe checkout, webhook/reconciliation |
| 10. Final discovery/UI integrations | AJAX load more, page-specific Vite entry, Google Maps engagement and Google company reviews | Progressive enhancement, bounded pagination, client loading/errors, browser key restrictions, cache and unavailable-state UX |

**Concrete API map (selected routes, not exhaustive):**

| Endpoint | Audience / purpose |
|---|---|
| GET /api/v1/jobs, /api/v1/jobs/{job}, /api/v1/search/jobs | Anonymous public catalogue with visibility rules |
| GET /api/v1/spa/companies/{company} | Public company summary |
| GET /api/v1/me, /api/v1/me/saved-jobs | Authenticated account API with ability enforcement |
| POST /api/v1/me/saved-jobs | Save with API idempotency controls |
| GET /api/v1/partner/companies/{company}/jobs | Partner user token with job-read scope plus tenant check |
| GET /api/v1/partner/status | Partner machine token and designated scope |
| GET /api/v1/spa/session, /profile, /applications, /interviews | Verified first-party session workflow contract |
| POST /api/v1/spa/jobs/{job}/applications | Server-side action for application submission |
| PATCH /api/v1/spa/applications/{application}/status | Authorized ATS transition |
| GET /api/v1/spa/companies/{company}/applications | Tenant-authorized applicants |
| POST /api/v1/webhooks/payments/{gateway} | Verified provider-origin event; no browser session trusted |
| POST /api/v1/webhooks/partner | Signed partner event |

Treat actual `php artisan route:list` and middleware/action source as authoritative. Typical API meanings: 200 read/update, 201 created, 204 no content, 401 unauthenticated, 403 unauthorized, 404 absent/not public, 409 conflict, 419 expired/missing Laravel CSRF, 422 validation, 429 throttled, 503 temporary dependency failure.

### Payment workflow — from browser to database to provider

**Product decision:** company owners/admins pay for a 30-day featured badge on an eligible published job, not an ATS subscription. The original implementation docs use example prices USD 9.99 / INR 799 (configured in integer minor units); approve pricing before launch. The feature does not bypass moderation or reorder ordinary search automatically. No full subscription engine, payouts, automated refund initiation or chargeback accounting.

```mermaid
sequenceDiagram
  participant UI as Blade / SPA / Next
  participant L as Laravel PaymentController
  participant DB as MySQL
  participant G as PaymentGateway
  UI->>L: authorized quote + request UUID
  L->>DB: reserve local order with snapshot (transaction)
  DB-->>L: existing/new order
  L->>G: create checkout outside SQL transaction
  G-->>UI: hosted checkout or dynamic QR via response
  G->>L: signed webhook
  L->>G: authenticated provider settlement lookup
  L->>DB: lock and verify order/amount/currency/transaction; atomic grant
  UI->>L: read status or authorized reconcile
  L-->>UI: authoritative order state
```

**Components:**
- `PaymentGateway` interface abstracts provider behaviour, `PaymentManager` chooses enabled gateway or configured/admin default, `PaymentServiceProvider` registers service dependencies.
- `Checkout`, `PaymentSnapshot`, `WebhookEvent` DTOs enforce explicit transport boundaries.
- `StartPayment`: verifies company/job and recent password; reserves local order using scoped request UUID and price/currency/duration snapshot. A repeated key retrieves prior order. Provider create happens outside the SQL transaction.
- `StripeGateway`, `PayPalGateway`, `RazorpayGateway` adapters implement provider-specific logic. UPI QR uses Razorpay's dynamic fixed-amount single-use QR mode, not screenshot proof or static VPA QR. PayPal approval and capture are separate; GET return is read-only.
- `ApplyPayment`: independently checks provider transaction identity, exact local reference, amount, currency and settled status; locks consistent row order, writes paid status, transaction, grant and feature deadline atomically. Unique constraints ensure no double grant.
- `ReconcilePayment`, scheduled `payments:reconcile` and queue job recover pending/uncertain orders. Stripe/PayPal can use deterministic provider request keys; don't blindly retry uncertain Razorpay checkout create.
- Webhook signatures and event receipts protect authenticity and replay. The browser redirect or QR scan does **not** prove settlement. A late refund/dispute flags manual review; it is not complete finance automation.

**Read:** `docs/phase-8/phase-8-final-payments-discovery.md`, `app/Payments/*`, payment migration, `PaymentAndDiscoveryTest.php`. Run sandbox tests for each configured gateway, duplicate create/replay, mismatch, cancel, expiry and concurrent MySQL fulfilment. Provider eligibility/credentials must be checked; no live charges are necessary for testing.

### AJAX, Maps and reviews

- Blade applicant lists keep the same authorized route and render escaped row partials. AJAX requests return HTML and next URL; progressive enhancement preserves normal pagination, status filter, bulk forms, loading/error and duplicate-row handling. `resources/js/pages/applications.js` is a page-specific Vite entry.
- Job location card uses stored display location and labels approximate location. Maps Embed can show location, nearby transit/cafés and user-entered commute origin; external Maps link works without embed key. `resources/js/pages/job-location.js` is loaded only where relevant. No invented office pin or automatic precise user location.
- Company reviews use Google place association and server-side `CompanyGoogleReviews` service with throttled route. Treat missing configuration, provider failure and stale cached review data as explicit UI states; verify API availability, quotas, display/attribution terms and key restrictions at launch.
- Google Calendar is an asynchronous integration; keep interview DB state authoritative, persist external correlation and reconcile failures. Revoking calendar consent must not erase internal interviews.

## Phase 9 — Full-stack testing, security and reliability

The original seven-task roadmap was subsequently broadened into a cross-stack verification phase. PHPUnit features are in main; `JobPortal-phase9-task1.patch` expands backend testing with Pest unit/feature/integration suites. Do not claim the patch was merged or that this audit ran tests.

| Workstream / task | Practical proof | Concepts |
|---|---|---|
| 1. Backend tests | Unit status/filter/payment logic; feature authentication/application; integration notification/interview/provider; factories and fakes | PHPUnit, Pest, Mockery, fake vs mock vs real dependency, Arrange-Act-Assert |
| 2. Frontend tests | React/Next form errors, route guards, contract parsing, store/selectors, query state | Vitest, RTL, user-event; tests observe user-facing behavior |
| 3. E2E | Candidate/recruiter/admin, unauthenticated and foreign tenant using browser | Playwright, isolated test fixtures, actual network/session/CSRF |
| 4. Contract tests | Validate public/SPA JSON schemas, error statuses, DTO parity | OpenAPI, schema compatibility, Zod parsing, backward-compatible changes |
| 5. Application security | IDOR across roles, XSS escaping, CSRF, request validation, SSRF allowlist, private uploads | OWASP, threat model and negative tests |
| 6. Auth security | Session revocation, cookie attrs, expired token, OAuth state, 2FA and scope/role escalation | Attack surface across Blade, SPA and BFF |
| 7. Payments/concurrency | Retry checkout, webhook replay, amount mismatch, two application submits, close/apply, interview double-booking | ACID, idempotency, locking, durable effects |
| 8. Profiling and load | Seed data, database EXPLAIN, queue lag, CPU/RAM, response p50/p95/p99 and error rate | Baseline, cold/warm cache, k6/JMeter equivalent, load vs stress vs soak |
| 9. Reliability audit | Redis/provider interruption, stale search results, worker termination, failed-job recovery, logs and backup restore | Fault injection, graceful degradation, operational runbook and SLOs |

**Testing hierarchy:** unit tests are fast and isolate pure logic; feature tests validate HTTP/domain integration; real infrastructure integration tests verify actual MySQL/Redis/HTTP behavior; browser E2E ensures user flow; load tests establish capacity. A fake provider test does not prove merchant enablement or callback correctness. SQLite cannot substitute for MySQL row-lock semantics.

**Known evidence:** `ApplicationLifecycleTest`, `RecruitmentDatabaseQueueTest`, `RecruitmentRedisQueueTest`, `PaymentAndDiscoveryTest`, `SearchWebhookCalendarTest`, `ReactSpaApiTest`, `ReactWorkflowApiTest` and MySQL race script. Later CI/runtime checks depend on applying the relevant patches.

## Phase 10A — DevOps, CI/CD and VPS deployment

| Actual task | Implementation / objective | Core concepts & status |
|---|---|---|
| 1. Docker | Build multi-stage Laravel image; Composer/PHP and Vite assets separate from runtime | Layers, build context, .dockerignore, image vs container, non-root, secrets out of image; main |
| 2. Docker Compose | Separate web/app, migration, MySQL, Redis stores, Horizon, scheduler/Reverb; persistence and startup health | Networks, volumes, Docker DNS, dependencies, ports, health vs readiness; main local learning stack |
| 3. Nginx/PHP-FPM | Real staging edge -> web -> PHP-FPM; static assets and WebSocket proxy, OPcache, limits, private storage isolation | Reverse proxy/FastCGI, TLS, request limits, trusted headers, immutable assets; separate patch |
| 4. Docker Hub | App and matching web images published with commit-specific tags/digests | Registry, immutable digest, scoped read/write credentials, provenance; patch |
| 5. GitHub Actions CI | Locked dependency install, tests/audits/build, disposable infrastructure smoke; report-only Pint/PHPStan initially | CI gates, artifacts, matrix, audit, branch protection; patch; code quality enforcement needs clean baseline |
| 6. Ubuntu VPS | Dedicated operator, hardening, Docker, Nginx, TLS/Certbot, dedicated restricted staging ingress | Linux services, SSH allowlist, firewall, DNS, certificate renewal, privileged Docker risk; patch/runbook |
| 7. CD | Serialized release, preflight, stop producers/workers, backup, one-shot migration, start healthy services and manifest promotion | Deployment lock, immutable images, maintenance window, safe rollback; patch |
| 8. Config/secrets | Separate local/staging env, no debug, secure cookies, sandbox-only credentials, staging guard | Least privilege, key rotation, private credentials, env validation, no logging secrets; patch |
| 9. Ops | Logs, health checks, queue delay, scheduler heartbeat, metrics, service restart and failed-job recovery | Monitoring vs observability, alerts, capacity, runbooks; patch |
| 10. Backup/restore | Quiesced DB + private/public file backup, separate encrypted offsite secrets, restore to isolated environment | RPO/RTO, restore drill, integrity/checksum, release/DB compatibility; patch |

**Architecture target:** internet → host Nginx (TLS/staging access) → loopback-only web container → internal PHP-FPM or Reverb; MySQL/Redis unpublished. Application, migration, Horizon, scheduler and Reverb are separate processes. Web image gets public assets only, never private CV/report volume.

**Why release is not simply git pull:** code, assets, dependencies and worker version must agree; database migration may be incompatible with old binaries. Use versioned images, serialized deploy, explicit migration, backup, verify health, then switch manifest. MySQL DDL can partially commit; never automatically run destructive rollback or restore over a live database. Prefer expand/contract migration and forward fix when schema changed.

**Source:** `docs/phase-10/phase-10a-task-1-docker.md`, task 2 Compose doc and saved `JobPortal-phase10a-tasks3-10.patch` (adds `compose.staging.yml`, `deploy/nginx`, `deploy/staging`, `phase10a.yml`, staging verification and tests). Current tree has the local Compose stack, not all target staging files.

## Phase 10B — AWS deployment and production maturity (planned)

| Study task | Practical mapping |
|---|---|
| Cloud fundamentals | IAM roles/policies, VPC/subnets/security groups, DNS/TLS, CloudWatch; avoid broad public inbound |
| Hosting | Start with a simple EC2/Docker deployment or assessed ECS/Fargate target; do not migrate just for buzzwords |
| Data services | RDS MySQL, managed Redis/ElastiCache when justified, private S3 for documents with least privilege/signed access |
| Scaling | Load balancer, stateless Laravel app, shared sessions/cache, separate queue worker scaling, Reverb design |
| Ops/reliability | CloudWatch metrics/logs/alerts, backups/restores, budget alerts, Secrets Manager/Parameter Store, immutable ECR images, CI/CD |
| Portfolio | Architecture diagrams, threat model, load benchmark, cost breakdown, staging URL and reproducible runbook |

AWS is a continuation of a verified VPS system, not evidence of hands-on AWS merely because the architecture is documented. Kubernetes, Kafka and microservices are *not* prerequisites for this project; learn later when they solve actual workload and reliability needs.

---

# Part III — Blade: first full product interface

Blade is already the server-rendered UI used while the backend phases were being built. It does not require a separate JavaScript SPA runtime to render a request. Laravel runs route/middleware/controller, policy and DB logic, then renders escaped HTML with server-provided data. Laravel session handles login; POST/PATCH/DELETE forms include CSRF; validation redirects back with errors and old inputs.

| Feature group | Blade paths and functionality | Skills |
|---|---|---|
| Layout and components | `resources/views/components/layout.blade.php`, job-card, input, card, badge/tag, dropdown, breadcrumbs | Blade component props/slots, layout consistency, responsive Tailwind, accessible forms |
| Auth/security | `views/auth`, `views/security`, `views/oauth` | Sessions, signed verification/reset, TOTP/recovery, account integration/PAT, social OAuth, password confirmation |
| Public search | `views/jobs/index/show/location-map` | GET query filters, pagination, server HTML, escaped descriptions, Maps |
| Candidate | `views/candidate`, `job_application`, `my_job_application`, discovery | Profile/CV, history, saved jobs/searches, recommendations, application and withdrawal, pagination |
| Recruiter/company | `views/employer_job_post`, `views/company`, `views/employer` | Tenant selector, job CRUD/lifecycle, applicants/bulk forms, reviews/evaluations, invitations and dashboards |
| Interviews | `views/interviews` | Timezones, status, schedule workflow |
| Payments | `views/payments` | Quote, provider handoff, status/reconcile, history, default gateway |
| Admin | `views/platform-admin` | Verification, moderation, reports, audit |
| Interactivity | `resources/js/app.js`, `realtime.js`, `pages/applications.js`, `pages/job-location.js` | Alpine/vanilla JS, Vite, page-level script loading, Echo, progressive enhancement |

**Example: form submission contract.** Form sends route method + CSRF + validated fields, server checks actor and current state, performs action, returns redirect with flash or validation errors. Do not use GET to mutate, trust disabled fields, or include sensitive CV on a public disk. Blade's `{{ }}` escapes; raw HTML needs explicit safe handling.

**Conceptual comparison:** Blade SSR and Next SSR both send HTML initially, but Blade renders PHP templates inside Laravel, while Next renders React on Node and consumes Laravel over HTTP. Blade forms do not require client-side state management libraries.

---

# Part IV — React + TypeScript SPA (18-task curriculum)

**Source:** `frontend/react/REACT-PHASE.md`, `REACT-STAGING.md`, `SEO-PHASE.md` and separate React exit patch.

React is an independent Vite browser application consuming Laravel API. Initial JS bundle hydrates/mounts the browser UI; public SEO shell is a separate Laravel/Nginx proposal/workflow, **not** true React SSR. The API remains authoritative.

| Task | Functionality and learning outcome |
|---|---|
| 1. Foundation | Independent `frontend/react` Vite, TypeScript, Tailwind, lint/build; learn JSX, component composition, type checking, strict tooling |
| 2. Design system/routing | Site/Auth/Dashboard layouts, shared UI primitives (shadcn-style components), responsive cards/forms, React Router nested/lazy routes, role boundaries |
| 3. Public UI prototype | JobExplorer, filter state, fixture/demo data and search/filter unit logic; distinguish mock UI from real backend state |
| 4. API client | Axios, timeouts/cancellation, typed DTOs and Zod runtime validation, pagination and error mapping; `src/lib/api/client.ts` and contracts |
| 5. Authentication | Laravel Sanctum cookie/CSRF, session provider, roles, login/signup/MFA/logout; expanded native social/reset/verification/password confirm flows via server callbacks |
| 6. Redux Toolkit | Typed company selection and ATS bulk selection; clear selections on tenant switch or logout, never store long-lived bearer tokens |
| 7. Query/state strategy | TanStack Query server cache/data lifecycle, Context session, Zustand UI preference, URL filters; query invalidation and error state |
| 8. Forms | React Hook Form + Zod, text/validation including PDF upload; server FormRequests are final authority, map field errors |
| 9. Public discovery | Real list/search/filter, details, company detail, save/apply; query URL as shareable state |
| 10. Candidate dashboard | Profile/resumes, skills/history, saved jobs/searches, recommendations, application history/withdrawal, interviews, notifications and invitation inbox |
| 11. Recruiter dashboard | Authorized company selector/counts, job create/edit/archive/restore/duplicate/review, ATS and bulk triage, notes/evaluations, interviews, member/invitation management |
| 12. Admin dashboard | Protected counts/charts and moderation, company verification, reporting/audit views; no generic unrestricted admin CRUD |
| 13. Realtime | Echo/Reverb private authorization, reconnect/refetch and scoped query invalidation |
| 14. Payments | Authorized payment history/quote/checkout/status/reconcile, recent password confirmation, hosted/QR provider flow |
| 15. Localization | i18next English/Hindi, locale preference; distinguish static UI translations from user-generated/backend strings |
| 16. Performance/UX | Route chunks, lazy chart, debounced search, loading/empty/error UI, accessibility and mobile layouts |
| 17. Tests | Vitest, Node test, RTL, Playwright mocked and staging browser scenarios; real live Laravel gate still necessary |
| 18. Independent deploy | React Docker image + Nginx fallback/proxy, GH React CI/staging workflow, protected environment, immutable image and rollback |

**Task numbering note:** tasks 4–18 are documented exactly in REACT-PHASE.md; the first three labels summarize the observed foundation and prototype rather than reproducing an unavailable exact original task title. Expanded workflow patch improves parity after the early task release.

### Explain the different state tools

| State | Preferred owner | Reason |
|---|---|---|
| Job filter/sort/page | URL query params | Bookmark/share/back-forward behavior |
| Text being typed; local dialog | useState / form state | Small local ephemeral state |
| Profile/jobs/applications/dashboard data | TanStack Query | Server cache, loading/retries, stale data and invalidation |
| Active recruiter company, bulk selection | Redux Toolkit | Explicit cross-screen workflow and predictable clearing |
| Session snapshot | Context provider + current server session lookup | UI knows user identity; never overrides API authorization |
| UI-only preference/demo state | Zustand/local state | Lightweight presentation store |

**Avoid:** duplicate server truth in Redux and Query, storing resume contents/tokens in local storage, optimistic updates to financial or unauthorized state, treating TypeScript types as runtime validation.

### Typical React API mutation

React Hook Form collects validated inputs → Axios sends same-origin SPA API request with credentials and XSRF → Laravel checks session and role/membership, FormRequest, transactional action → JSON success/error → TanStack Query invalidates related keys → route/view displays server-confirmed result. A 422 maps to fields; 401 prompts sign-in, 403 forbids, 419 refreshes CSRF/session safely. Do not retry financial writes without a stable idempotency key.

### React SEO and exit phase

The SEO docs describe a public Laravel-generated HTML shell with escaped metadata and JSON-LD, canonical numeric URLs, index controls, sitemap, Google indexing integration, and React replacing the shell on mount. Private routes remain CSR. The React exit patch supplies missing backend controllers/services/routes/tests and release gate; those PHP SEO files did not appear in the reviewed main tree. **React SEO is not verified merely because SEO client files exist.**

For canonical public pages, unavailable/expired/held/unpublished jobs must be genuine 404; filtered or duplicate variants noindex; only reliable data in JobPosting structured markup. One canonical public frontend should be indexable. Google API acceptance is not guaranteed indexing. Confirm staging access control separately—robots/noindex are not security controls.

**Remaining Blade-only or partially ported workflows:** some 2FA enrollment/social linking, Google reviews/maps, Google calendar provider connections, platform payment default controls, CV previews, specialized candidate discovery/job reporting and full localization/accessibility were identified as parity limits in REACT-STAGING. Review before removing Blade.

---

# Part V — Next.js App Router (Tasks 1–10)

**Source:** `frontend/next/NEXT-PHASE.md`, `frontend/next/src/app`, `frontend/next/src/lib`, commit with tasks 2–10. Next is another independently deployable frontend, not the successor to all Laravel code.

| Task | Functionality | Concept to explain / files |
|---|---|---|
| 1. Foundation/public pages | App Router, root redirect, /jobs, /jobs/[jobId], /companies/[companyId], typed server fetch, filters, not-found/error | RSC vs Client Components, SSR, dynamic params, TypeScript/Zod; `jobs.server.ts`, public-client |
| 2. API contracts & session boundary | Browser same-origin BFF allowlist, filtered Laravel session/XSRF cookies, body limits, authorized PDF responses; anonymous GET server reads | BFF, SSRF/open proxy prevention, private no-store; `bff-policy.ts`, `bff.server.ts`, `app/api/[...segments]/route.ts` |
| 3. Authentication | Native login/register, reset/forgot, verify, provider login/signup, MFA and protected role layouts | Server session checks, credentialed fetch, no secret in client, session cookie boundary; `session.server.ts`, auth pages |
| 4. SEO/i18n | Canonical/meta, conditional JobPosting, robots/sitemap, en/hi public listing; disabled indexing by default | generateMetadata, SSR HTML, noindex, hreflang, truthful structured data; `seo.ts`, `sitemap.ts`, `robots.ts` |
| 5. Public interactive | Save/apply from Next detail, upload CV or saved resume, RHF/Zod/Query, search action example | Client islands, mutation handling, server actions tradeoffs; `JobActions.tsx`, `app/jobs/actions.ts` |
| 6. Candidate dashboard | Profile/resumes, saved items, history, interviews, notifications | Protected layout, query state, explicitly authorized PDF routes |
| 7. Recruiter/admin | Company/job lifecycle, ATS/bulk/evaluation/interviews, membership/invitation, moderation/audit | Server role boundary, local Redux state, Laravel tenant authorization |
| 8. Realtime/payments | Private Reverb, payment quote/checkout/status and reconciliation; persist request identity across uncertainty | WSS, private auth, password confirmation, provider-safe retry |
| 9. Rendering & performance | Uncached SSR public jobs, Suspense streaming, request-time dedupe; career-guide ISR for non-sensitive content | RSC, SSR/CSR/SSG/ISR, cache isolation, streaming, accessibility/CWV |
| 10. Deployment/verification | Standalone image, health route, staging Compose, BFF tests and smoke, documented CI/contract parity/browser gates | build-time public env vs server runtime env, security headers, independent release |

**Reconciliation flag:** reviewed tree contains App Router workflow/BFF/SEO files and staging Compose. NEXT-PHASE.md describes `frontend/shared` canonical DTO sync plus Next workflow/browser gate; the root shared directory and Next-specific GitHub workflow were not visible in the pinned tree. Inspect `frontend/next/package.json`, `git ls-files` and actual imports/scripts before asserting full Task 10 completion. Reconcile missing generated/ignored files and lockfile/build; run checks.

### Rendering modes

| Mode | Where HTML/data is built | Appropriate JobPortal example |
|---|---|---|
| CSR | Browser after initial shell | React SPA authenticated dashboard |
| SSR | Server per request | Live jobs list/detail/companies in Next, Blade forms |
| RSC | React server-only rendering; can be dynamic or cached according to route policy | Next public job data and server layouts; no browser-only hooks |
| SSG | Build-time static HTML | Stable informational content when appropriate |
| ISR | Static content periodically regenerated/revalidated | Non-sensitive career guide, not immediately mutable live jobs |
| Streaming/Suspense | Server progressively emits ready areas | Job results under loading boundary |

Never cache private sessions, CV, tenant dashboard or authoritative payment result in a shared public Next cache. Live job removal matters more than ISR benchmark gains; keep no-store until reliable invalidation policy exists.

### BFF and session security

```mermaid
sequenceDiagram
  participant B as Browser
  participant N as Next BFF
  participant L as Laravel
  B->>N: GET public page
  N->>L: fixed public API GET (no browser credentials)
  L-->>N: validated public data
  N-->>B: server HTML
  B->>N: first-party auth or private mutation + CSRF
  N->>L: allowlisted method/path; filtered session & XSRF
  L->>L: authenticate, authorize, validate, transact
  L-->>N: controlled JSON or private PDF
  N-->>B: no-store response
```

Do not forward arbitrary Authorization headers or upstream URLs. Validate origins/paths, enforce content and response limits, avoid following untrusted redirects. Webhook and OAuth callbacks terminate at Laravel's trusted canonical origin; BFF is not a public generic proxy. `SPA_FRONTEND_URL` is currently a single configured callback destination. Selecting Next may cause React-initiated OAuth/email/payment callbacks to return to Next. Supporting concurrent independent SPA callback destinations requires trusted origin selection stored in initiating session/order, not user-controlled redirect parameters.

### Frontend deployment and selection

| Frontend | Local example | Best use |
|---|---|---|
| Blade | http://localhost:8000 | Full backend learning, simple deployment, advanced admin/integration workflows |
| React | http://localhost:5173 | SPA workflow practice, complex interactive dashboard |
| Next | http://localhost:3000 | SSR public SEO and an independent full-stack UI practice |

Use consistent hostname (do not mix localhost/127.0.0.1), exact Sanctum stateful domains, scoped cookies and trusted HTTPS origins in deployment. Only build-time browser-safe values may use VITE_ or NEXT_PUBLIC_. Keep provider keys, Reverb secret, Laravel APP_KEY off clients. Do not index identical catalogues on multiple origins. Preserve one stable set of canonical URLs and verify real 404 behavior with JavaScript disabled.

---

# Part VI — AIEngine integration (separate repository, work underway)

## 1. Why use FastAPI instead of putting every AI feature directly into Laravel?

Laravel's existing architecture can call a text-generation API, but AIEngine is intended to become a reusable AI execution platform for JobPortal, LaraCom, Grandlane and other verticals. Python offers practical tooling for structured LLM orchestration, document extraction, retrieval, embeddings, evaluation and agents. Keeping those concerns separate avoids coupling recruitment business logic and AI provider/model behavior.

However, an extra HTTP service introduces network failures, authentication, contracts, databases, asynchronous tracking, costs and deployment complexity. Start with one small production-like feature, not a fleet of AI microservices.

### Ownership and public trust boundary

| Laravel/JobPortal owns | AIEngine owns | Frontends own |
|---|---|---|
| User identity, company membership and role; job/application/resume and policy; consent/visibility; authorization; write actions; billing; business audit; job orchestration and UI-facing feature grant | AI workflow execution, provider adapters, prompts/schemas, extracted and derived data, AI run metadata/status, retrieval index, metrics and evaluation | Forms, task status, draft/evidence review and human confirmation; safe display of results |
| MySQL authoritative database and private document source | PostgreSQL execution metadata, Redis rate/cache/coordination, Qdrant derived representation | Blade, React, Next each call Laravel; no direct provider API keys |

**No shared DB credentials. No direct browser-to-AIEngine authorization.** AIEngine must validate the caller app, signed tenant/actor and feature scope; Laravel must independently authorize before exposing results or applying edits. A tenant identifier cannot come untrusted from a form. An AI score is not an employment decision.

```mermaid
flowchart LR
  UI[Blade / React / Next] --> LG[Laravel AI Gateway]
  LG --> Auth[Policy + validation + quota]
  Auth --> SQL[(MySQL / run reference)]
  Auth --> H[Queue or bounded sync]
  H --> F[FastAPI /v1 authenticated route]
  F --> P[(PostgreSQL run ledger)]
  F --> R[(Redis)]
  F --> W[AI workflow]
  W --> D[DeepSeek adapter]
  W -. optional future .-> O[OpenAI adapter]
  W --> V[(Qdrant)]
  F --> LG
  LG --> UI
  UI --> Human[Review & confirm normal action]
```

The master roadmap has an OpenAI feature stage, but the current delivery instructions deliberately omit Phase 04 and use an optional local FastEmbed adapter for Qdrant. Keep OpenAI as a documented future option, **not** a prerequisite for Qdrant or a completed feature.

## 2. AIEngine task map

The authoritative working plan is the saved `00_AIEngine_Master_Roadmap.md` and related numbered phase guides. The repository was still initializing when reviewed; the following is target architecture/curriculum, not a live integration audit.

| AI phase | Tasks and expected outcome | Competencies |
|---|---|---|
| 01. FastAPI foundation (F1–F9) | Python project structure, FastAPI app/routers, Pydantic settings and schemas, dependency injection, PostgreSQL/SQLAlchemy/Alembic, Redis, service auth, Docker, unit/integration tests | Python typing, async/sync boundaries, lifespan/resource management, migrations, HTTP status/schema, config and secrets |
| 02. Gateway (L1–L6) | Gateway interface/config; derive context from policy; first JD generation vertical slice; job tracking/atomicity/idempotency; UI/streaming; operational feature flags/limits | Laravel Http client, signed service credentials, DTO, queues and polling/SSE, timeout and failure UI |
| 03. DeepSeek (D0–D5) | Provider abstraction and five validated generation/extraction/analytics workflows (below) | Prompting, structured output, schema validation, token budget, hallucination controls |
| 04. OpenAI (O1–O5) — deferred | Embeddings, extraction/multimodal, audio, read-only tool calls and streaming as optional extension | Model/provider selection, data privacy, embedding lifecycle, tool safety; current delivery excludes this phase |
| 05. Qdrant (Q0–Q5) | Collection/index schema, local embedding alternative, semantic job search, resume–JD evidence, similar jobs, hybrid recruiter retrieval and RAG assistant | Dense/sparse retrieval, vector/index structure, cosine/dot distance, payload filters, hybrid ranking, reindex and metrics |
| 06. Security/evals/optimization (S1–S8) | Threat model, privacy, prompt/tool safety, eval fixtures, cost controls, caching/index lifecycle, resilience/concurrency, observability | Prompt injection, tenancy, PII minimization, regression evaluation, quotas, retries and tracing |
| 07. Agent/deploy (A1–A4/P1–P6) | Tool workflows, human approvals, LangGraph/domain adapters, agent eval; containers/secrets/CI, monitoring, load/failure tests, staging, later AWS | Bounded agent graph, typed tools, policy, approval, LLMOps, independent release |
| 08. Transfer playbook | Setup/runbook, learning exercises, adapting reusable service boundaries for LaraCom/Grandlane/Event platform | Domain adapter, contract discipline, transferable use cases and operational evidence |

## 3. Feature implementation catalogue — initial vertical: recruitment

Each UI action below is a proposed integration through Laravel and AIEngine. Provider output must be validated and reviewed; no unreviewed business writes.

| Feature / task | User workflow | Data and backend behavior | Frontend / acceptance |
|---|---|---|---|
| D1 Job description generator | Recruiter supplies role/skills/work type; generate editable draft | Laravel authorizes company/job; FastAPI structured title/description/responsibilities/requirements; no invented pay/benefits; Laravel persists normal draft only after human confirmation | Draft preview and editable fields; verify permission and output schema, provider outage fallback |
| D2 Resume parser | Candidate uploads consented PDF; generate structured profile draft | Private doc fetch server-to-server or bounded extraction; reject malformed/oversize docs; extract explicit skills/work history, evidence spans, uncertainty | Candidate reviews and corrects before profile update; no sensitive traits inferred |
| D3 Resume–JD evidence | Authorized recruiter views evidence against defined explicit requirements | Laravel grants access to application; AI retrieves relevant CV excerpts and requirement map, flags missing evidence, not a hire verdict | Show evidence and unknowns, no auto-reject or arbitrary applicant score; cross-tenant tests |
| D4 Interview question generator | Recruiter selects job/interview scope, drafts role-relevant questions | Generate questions mapped to skills and rubric; avoid discriminatory/protected-attribute questions | Edit/approve questions; human judgment during interview |
| D5 Analytics assistant | Recruiter asks about pipeline metrics | Laravel calculates authorized counts/aggregates; AI summarizes the exact provided figures, no direct SQL access or invented metrics | Show data range/source and limitations; test arithmetic/factual grounding |
| Q1 Semantic job search | Candidate natural-language query for roles | Embed query, Qdrant retrieves public job IDs; apply explicit facets; Laravel rechecks published/current status and paginates | Return current authorized jobs; SQL fallback if vector service fails |
| Q2 Resume–JD semantic evidence | Locate relevant snippets in authorized CV for specific job requirement | Versioned chunk embeddings, scope by permitted source document/application/tenant | Return cited text spans with missing evidence; similarity is not qualification probability |
| Q3 Similar jobs | Read job detail and find related published roles | Reuse stored job vectors; Qdrant near-neighbor search + explicit business rules + current DB visibility | Recommendation cards; refresh when source versions change |
| Q4 Hybrid recruiter search | Authorized recruiter searches candidate evidence by keywords/skills | Combine keyword and semantic signals, constrain permitted candidate/application IDs and profile visibility; final Laravel permission checks | Evidence-based discovery, no implicit cross-company access or automated hiring ranking |
| Q5 Recruitment knowledge RAG | Ask about company-specific hiring policy/process | Index only authorized company docs, retrieve chunks, construct bounded prompt with citations, abstain if insufficient | Show citations and uncertainty, verify citation access and source validity |

**Do not confuse technologies:** Qdrant is a vector search database, not an LLM. Embedding model turns text into a vector; DeepSeek text generation is separate. Meilisearch/SQL remains the non-AI keyword/filter fallback. RAG = retrieve relevant authorized context, then generate a grounded answer. Fine-tuning changes model behaviour and is not required for the initial features.

## 4. First vertical slice: generate a job description (proposed contract)

Illustrative endpoints and field names; align with the actual AIEngine phase 02 patch before implementation.

```mermaid
sequenceDiagram
  participant R as Recruiter UI
  participant L as JobPortal Laravel
  participant DB as Laravel DB
  participant A as AIEngine
  participant M as Model provider
  R->>L: POST AI draft request + idempotency key
  L->>L: verified session/company policy/input/budget
  L->>DB: create or reuse scoped AI request record
  L->>A: authenticated service request (tenant, actor, scope)
  A->>A: Pydantic validate and reserve run
  A->>M: bounded prompt + provider config
  M-->>A: proposed structured output
  A->>A: output validation, usage & result status
  A-->>L: run ID/status/result reference
  L->>L: recheck permission before returning draft
  L-->>R: draft / retryable error
  R->>L: human-reviewed ordinary job update
  L->>DB: existing JobPortal action & audit
```

| Boundary | Responsibilities |
|---|---|
| UI → Laravel | Normal first-party auth/CSRF; idempotency key/fingerprint, job/company selection and safe required inputs |
| Laravel → FastAPI | Internal HTTPS/network, short-lived scoped service JWT or approved equivalent; configure app issuer, audience, actor, tenant and scope; no browser-supplied identity or direct exposed provider key |
| FastAPI → provider | Fixed allowlisted endpoint; bounded max tokens, request timeouts, provider key in server secrets, safe schema, redact logs |
| FastAPI → Laravel | Typed error/result/status; correlation ID, execution metadata and usage; no provider secrets |
| Laravel → UI | Recheck policy; allow preview/correction, reason and status; return only allowed fields |

Example draft output (illustrative):
```json
{
  "schema_version": 1,
  "title": "Backend Engineer",
  "responsibilities": ["Maintain versioned HTTP APIs"],
  "required_skills": ["PHP", "SQL"],
  "assumptions": ["Compensation has not been provided"],
  "warnings": ["Employer must verify the final description"]
}
```

Run states: queued → running → succeeded/failed/cancelled (design). For long tasks avoid holding a Laravel HTTP worker open; return 202 + run ID, poll or send a private realtime refresh when results are available. For short requests start with bounded sync. Retrying the same operation returns the existing run, not a fresh paid generation. Revalidate policy on result read, not only at start; membership may have been revoked.

## 5. Embedding lifecycle and Qdrant optimization

**Goal:** do not repeatedly embed the same CV or JD for every comparison.

1. Laravel owns source document/job version and canonical ID. On a committed create/update, enqueue index intent with entity ID/version. Use durable outbox if losing updates is unacceptable.
2. Normalize/extract safely; deterministically chunk text and calculate content hash. Keep parser/chunker/embedding model version in the identity.
3. Store unique mapping for `app + corpus/tenant + document version + model + chunk hash`. Compare with previous version; reuse identical authorized chunks where privacy policy permits; embed only changed chunks.
4. Upsert deterministic vector IDs with metadata: app, tenant or public corpus, entity/version, chunk ID, visibility, embedding model. Use payload filters at query time. Do not trust per-request tenant from a browser.
5. Recheck latest source state and permission in Laravel when returning IDs/snippets. Qdrant can lag; deleted/withdrawn/private/expired records must not leak.
6. Delete/tombstone obsolete versions and derived vectors on document changes, revoked access, account deletion or retention policy. Reconciliation detects missing/stale vectors.
7. Change model/dimension by building a new versioned collection, evaluating retrieval, then controlled alias/cutover. Do not mix incompatible dimensions or embeddings.

**Cost model:** generation cost ≈ input tokens × unit input price + output tokens × unit output price; embedding cost depends on provider/model and indexed text volume. Measure actual usage per feature/tenant, apply max tokens/runtime/budgets and rate limits. Local FastEmbed can remove provider embedding charges but still costs compute, memory, model downloads and operations. Avoid cross-tenant caches of prompts/results.

**Quality metrics:** retrieval precision@k, recall@k, MRR/nDCG where labels exist, citation relevance, grounded answer accuracy and abstention; track latency p95, error rate, cost per successful request and cache hit rate. Use synthetic/respectfully authorized examples—never export customer CVs for demos.

## 6. AI failure and safety engineering

| Risk | Design response / test |
|---|---|
| Prompt injection in resume or retrieved content | Treat content as untrusted data, not instructions. Typed tools, allowlisted read-only actions, prompt boundary, test adversarial documents |
| Cross-company leakage | Derive app/tenant/actor from trusted policy, filtered retrieval plus reauthorization on return, scoped cache; explicit two-tenant eval |
| Sensitive personal data | Minimize source text, consent/retention, no PII in logs/prompts unless necessary and authorized; delete derived data when required |
| Hallucination | Structured output schema, citations/source spans, exact DB metrics, unknown/abstain behavior; reviewed drafts |
| Duplicate paid request | Key with scope/fingerprint and stable run record, safe retry policy, uncertain-provider state and budget accounting |
| Model/server outage | Bounded timeout/backoff, circuit breaker as appropriate, manual non-AI path, visible error states |
| Tool misuse | Allowlisted read-only tools by default; actual writes require explicit human confirmation and ordinary Laravel policy/action |
| Model regression | Version prompt/model/schema/eval datasets; run regression before upgrade; feature flag and rollback |
| Long job queue saturation | Separate concurrency cap, bounded backlog, per-tenant rate/budget; observe queue lag and retry exhaustion |
| Agent runaway | Bounded steps/time/token budget, tool permission per call, explicit terminal state and approval checkpoint |

A recruitment AI service should assist with evidence and administrative drafting, not automatically accept/reject candidates, infer protected characteristics or make unsupported employment suitability predictions. Human decision-makers must review accurate, relevant evidence against job requirements.

## 7. Agentic AI and LLMOps extension

Start with deterministic tool orchestration, not a chatbot that can execute unrestricted operations. Example: a recruiter asks for an interview preparation pack. Agent fetches authorized job requirements and explicit applicant evidence, uses typed read-only tools, generates rubric/questions, stops for review. Laravel persists approved edits through existing interview or application review actions.

LangGraph can model explicit state and transitions, checkpoints, retries and human approval. MCP can expose typed tools/resources when a real interoperability need exists. A tool server does not bypass application policies. Logging should capture tool type/status and correlation ID, not document content. Version prompt/model/embedding/schema along with release; monitor provider error, budget, retrieval quality and agent stop conditions.

**Deployment:** AIEngine runs as its own non-public service/container, PostgreSQL/Redis/Qdrant on private networks with separate credentials and backups. Laravel talks to trusted internal endpoint. Health checks distinguish process readiness from backend readiness; no generic prompt or arbitrary URL proxy. CI tests validators, authentication/tenant scope, provider fakes, retrieval filter, run dedupe and evals. Use opt-in sandbox/paid smoke separately from ordinary CI. Deploy behind feature flags and roll back without breaking existing JobPortal workflows.

---

# Part VII — End-to-end scenarios to master

Use these as practical portfolio demonstrations. For each trace HTTP route → middleware/policy → DTO/validation → action/service → model/migration → event/job/cache → frontend refresh → tests. Draw the sequence without reading this document.

| Scenario | Happy path | Negative / concurrency case to demonstrate |
|---|---|---|
| 1. Account identity | Register → verify → login → logout → reset | Wrong password, throttle, reused reset, stale session, 2FA challenge |
| 2. Company isolation | Authorized member switches company, lists its jobs | Tenant B IDs, inactive member, role tampering, CV download forbidden |
| 3. Recruiter publishing | Draft → approval → scheduled/published → closed/expired | Invalid transition, held/unpublished/expired public returns 404 |
| 4. Candidate apply | Saved resume/PDF → request → application/history → confirmation | Concurrent duplicates, closed job during submission, another user's resume, DB/storage fault |
| 5. ATS | Review → shortlist → interview → offer/hire/reject; candidate sees history | Stale status update, unauthorized actor, bulk input containing another company's ID |
| 6. Interview | Slot in timezone → reminders → reschedule/cancel → calendar sync | Overlap, invalid slot, provider token revoked, reminder retries |
| 7. Search | Filter DB/Scout, paginate, saved search and alert | Stale index job no longer public; unauthorized private candidate discovery |
| 8. Report/async | Recruiter queues CSV, sees completion notification, downloads privately | Worker restart, duplicate retry, other tenant URL, retention cleanup |
| 9. Payments | Quote → reserve order → provider test checkout → verify → grant → reconcile | Replay, mismatched price, uncertain create, duplicate settlement, late refund/dispute |
| 10. Live refresh | Recruiter updates status, candidate private channel triggers refetch | Unauthorized channel, network drop, reconnect and current status |
| 11. SEO | Next public HTML and metadata, true 404, canonical/filter rules | expired job, filtered page, nonpublic data absent from HTML |
| 12. Full-stack deploy | Build and release Laravel/React/Next independently; run authorized smoke | stale version, failed migration, restart, backup restore & rollback limits |
| 13. AI JD generator | Recruiter allowed → AI draft → human approve normal Laravel save | revoked membership, malformed output, retry, quota or provider error |
| 14. AI Qdrant retrieval | Authorized source index → semantic lookup → policy recheck → cited result | modified/deleted document, stale vector, cross-tenant filter, provider unavailable |

## Operational commands (use isolated local/test environments)

These illustrate the existing conventions. Read repo docs and environment prerequisites first; do not run destructive migrations, volume removal or production resets. Verify command/script availability on the exact branch before invoking.

```bash
# Laravel root
composer install
npm ci
npm run build
php artisan route:list
php artisan migrate:status
php artisan test
php artisan test --filter=TenantRbacTest
php artisan test --filter=ApplicationLifecycleTest
php artisan test --filter=PaymentAndDiscoveryTest
php artisan schedule:list

# Local Redis/Horizon configuration verified first
php artisan jobs:horizon-check
php artisan horizon
# Alternatively the database queue only if intentionally configured:
composer queue:database

# React, independent terminal
cd frontend/react
npm ci
npm run check
npm run dev
npm run test:e2e

# Next, separate terminal from repo root
cd frontend/next
npm ci
npm run check
npm run dev
# After a successful standalone build:
npm start
```

For setup use each frontend's .env.example, Laravel's configuration, and the existing Docker/Compose task notes. Real Redis tests require opt-in isolated Redis as documented. MySQL race tests require dedicated disposable schema; use `tests/Support/mysql-application-race.php` instructions. Keep provider test credentials out of git. For deployment use the saved Phase 10A patch runbook once reconciled.

---

# Part VIII — Competency matrix, 4–5 YOE learning plan and interview preparation

## 1. Skills matrix — evidence beats tool memorization

| Skill | What this project can teach | Proof you should produce |
|---|---|---|
| PHP/Laravel internals | Container, middleware, providers, requests, policies, events, queues, scheduler | Implement a new protected use case without copying, explain dependency graph and lifecycle |
| Database/SQL | Schema, relational joins/pivots, migrations, constraints, indexes, transactions, locking | Draw ERD, write SQL independently, compare plans, run concurrency test |
| API/backend design | Versioning, JSON contracts, auth, authorization, rate limits, error mapping, idempotency | Add versioned resource with contract/security tests and document API |
| Distributed systems basics | External HTTP, caching, queues, websocket, search eventual consistency | Demonstrate failure/retry, outbox design, safe invalidation and reconciliation |
| Security | IDOR, CSRF, XSS, SSRF, OAuth/2FA, private upload, rate limits, secrets | Threat model and negative regression suite, identify residual risks |
| Payments | Provider adapter, idempotent checkout, durable settlement, webhook/reconciliation | Sandbox test evidence for each selected gateway; trace crash windows |
| React/TypeScript | Components, hooks, router, query/state, schema, forms, tests | Independently build workflow and test invalid/unauthorized/error states |
| Next.js | RSC/SSR/BFF, streaming/cache, protected layouts/SEO | Demonstrate SSR HTML, no-store private response, true 404, strict BFF allowlist |
| DevOps | Docker, nginx, CI, release, migrations, logging/basics/backup, AWS foundation | Release exact commit, explain network and health, verify isolated restore |
| Testing/reliability | Unit/feature/integration/E2E/load/security, observability | CI evidence and measured performance with realistic fixture |
| AI engineering | FastAPI, provider adapters, structured generation, Qdrant, RAG, evals, AI safety | Vertical slice with auth, cost/quality metrics, retrieval isolation, human review |
| Engineering communication | Design decisions, tradeoffs, incidents, docs | Concise ADRs, runbooks, PRs and architecture explanations; not a list of libraries |

## 2. Interview questions you should answer using this project

| Question | Strong answer structure |
|---|---|
| Auth vs authorization? | Session identity first, policy with resource ownership and membership second. Demonstrate cross-company denial. |
| SQL unique constraint vs exists check? | Both simultaneous requests can pass precheck; DB constraint is final arbiter; duplicate gracefully mapped. |
| Race between job closing and applying? | Both lock same job row in consistent order; reload state and validate inside transaction. |
| Why not call Stripe inside DB transaction? | Network latency holds locks; local reserve first, provider request outside transaction, reconcile uncertainty, final grant atomically. |
| What if provider charges then response is lost? | Persist stable order identity, avoid blind duplicate creation, verified webhook/lookup reconciliation; provider idempotency support varies. |
| How do you stop duplicate webhooks? | Verify signature, bind to order and provider settlement, unique event/transaction/grant, atomic DB apply. |
| What is after-commit vs outbox? | After-commit prevents notification on rollback but may lose dispatch after crash; outbox event record in same transaction with retriable delivery. |
| How are Redis and Horizon different? | Redis storage/queue; Horizon manages Redis workers and metrics; neither provides exactly-once delivery. |
| How do you invalidate cache? | Scoped key/version/TTL, invalidate after committed mutations; authoritative policy/public visibility recheck. |
| Why cursor pagination? | Stable keyset order and efficient indexed traversal; tradeoffs random page access and mutable ordering. |
| N+1 diagnosis? | Observe SQL count, eager load selected relationships and withCount; measure explain, not guess. |
| Does CORS prevent unauthorized API use? | No; browser cross-origin policy, not server auth. Check auth, policy, CSRF and allowed origins. |
| Sanctum vs Passport? | First-party cookie/PAT vs OAuth2 delegated partners with scopes; avoid duplicating authentication mechanisms. |
| OAuth vs OIDC vs JWT? | Authorization delegation protocol, identity layer, and signed token format respectively. A JWT isn't automatically trusted. |
| What state belongs in Redux vs Query? | Query owns fetched remote state; Redux appropriate for local cross-workflow selection; URL filters; context session. |
| Is a Next Server Component SSR? | RSC renders server-side component payload; runtime choice/dynamic caching determines when page is rendered. Explain SSR vs SSG/ISR. |
| How do you protect BFF? | Explicit method/path allowlist, no untrusted upstream URLs or bearer forwarding, cookie/CSRF boundary, no-store private data. |
| How to rollback schema changes? | Immutable app releases, expand/contract, compatibility, backups and restore tests; don't assume MySQL DDL is transactional. |
| How to design AI without leaking CVs? | Scope from Laravel policy, internal signed credentials, minimal data, tenant retrieval filter AND result reauthorization, delete derived index. |
| Why use Qdrant vs SQL? | Semantic retrieval for meaning; SQL for exact filters and business authority. Hybrid + current DB recheck. |
| How can you evaluate AI output? | Labeled representative cases and adversarial fixtures, schema/citation/grounded metrics, latency/cost, regression on model/prompt change, human review. |

## 3. Recommended 8-week consolidation (after implementing patches)

This is a suggested revision sprint, adjustable to your schedule; it is not a guarantee of job level. Given your ~3 years WordPress/PHP experience, the highest ROI is converting familiar plugin/API work into transferable backend engineering judgement.

| Week | Focus | Required deliverable |
|---|---|---|
| 1 | Laravel lifecycle + security + tenant model | Draw ERD/request flows, explain auth/policy, independently add one authorized endpoint and tests |
| 2 | SQL/Eloquent and transactions | Profile seeded workload, write two complex SQL queries, run actual MySQL duplicate/close race |
| 3 | ATS, queues, cache, realtime | Reimplement an event/job, force retry/reconnect and prove no incorrect DB side effect |
| 4 | Advanced auth, search & payment | Trace Sanctum/Passport and one sandbox gateway, demonstrate replay and reconciliation |
| 5 | React | Build one full workflow without copying, add Zod and component/E2E tests; clear tenant state correctly |
| 6 | Next.js | Build a server-rendered page and authorized client workflow, inspect HTML/caching, resolve missing files/CI |
| 7 | DevOps and reliability | Reconcile Phase 10A patch; deploy synthetic staging, run tests/backup+restore, record release SHA and benchmark |
| 8 | AIEngine first feature | JD generation vertical slice end to end, authenticated result review, fallback, eval and usage metrics. Continue Qdrant features afterward. |

Parallel habit: practice DSA and SQL regularly, and one system-design exercise per week. This project does not replace coding interview problems, communication, production team experience or actual on-call incident handling.

## 4. Definition of readiness checklist

### Backend
- [ ] I can explain all core tables/relationships and migrations without reading source.
- [ ] I can implement CRUD and a state-changing action with policy, validation, transaction and regression tests.
- [ ] I can identify time-of-check/time-of-use bugs and demonstrate actual DB locking under parallel requests.
- [ ] I can distinguish after-commit dispatch, outbox, retry and exactly-once claims.
- [ ] I can profile slow queries and show measured change with real data.
- [ ] I can trace checkout, signed webhook, provider lookup, DB grant and uncertain-state reconciliation.
- [ ] I can explain session, cookie, CSRF, Sanctum, Passport and provider state/linking.

### Frontend
- [ ] I can implement the same business workflow in Blade, React and Next without duplicating backend rules.
- [ ] I can explain server state vs client state, component/hook architecture, typed runtime DTOs and errors.
- [ ] I can demonstrate Next SSR/CSR/RSC/ISR boundaries, BFF filtering, canonical SEO and private cache exclusion.
- [ ] I have browser tests for guest/candidate/recruiter/admin and cross-tenant denial.
- [ ] I can show responsive keyboard-usable UI, loading/error/empty states and measured browser performance.

### Reliability and deployment
- [ ] Review and reconcile Phase 7 outstanding scope, Phase 9 Task 1, Phase 10A tasks 3–10, and React exit patch.
- [ ] Confirm Next shared-contract, CI and test file parity and all standalone builds.
- [ ] Execute Laravel/MySQL/Redis, React and Next tests, document exact commit and actual results.
- [ ] Verify provider sandbox callbacks, mail delivery, realtime subscriptions and payment failure/replay.
- [ ] Deploy only to protected staging first; validate HTTPS, env, worker/scheduler, observability, and backup restore.
- [ ] Measure representative latency/error/throughput; write SLO targets and compare measured evidence.
- [ ] Save runbook and architecture case studies: security, transaction race, payment recovery, SEO and CI release.

### AI
- [ ] Complete one authorized Laravel → FastAPI → provider → UI flow with human confirmation.
- [ ] Run tenant isolation/authorization tests including revocation and stale data.
- [ ] Demonstrate incremental vector upsert/delete, filtered retrieval and Laravel ACL recheck.
- [ ] Evaluate accuracy/citations, prompt injection, cost, latency, retry and fallback.
- [ ] Deploy independently with feature toggles; no AI failure should block ordinary ATS workflows.

**Final advice:** Completing a project with many features is not equivalent to having 4–5 years of production experience. You become convincingly mid-level by being able to design, implement, debug, measure, defend tradeoffs and own failures independently. Prioritize the critical paths (tenancy, SQL, application races, payment, real deployment, one reliable AI vertical slice) over adding more stacks. A well-tested feature with a documented failure mode is more valuable than five libraries added to a résumé.

---

# Appendix A — Source and study references

## User/repository-specific sources used

- [Pinned JobPortal tree](https://github.com/TejashviSharma09/JobPortal/tree/294b27f71ea1cd3a38ed90a18acd54bf5dae3592) and repository routes, package manifests, model/service/test inventory; inspected representative application submission, enum and payment manager code. Tree inventory alone is not proof of runtime behavior.
- Original `JobPortal_Revised_Roadmap.md` (22 Dec 2026, saved master reference): phases and individual task commitments.
- JobPortal in-repo `docs/phase-2`, `docs/phase-3`, `docs/phase-4`, `docs/phase-5`, `docs/phase-6`, `docs/phase-8` and phase 10 local Docker docs; exact phase documentation can be read alongside code.
- `frontend/react/REACT-PHASE.md`, `REACT-STAGING.md`, `SEO-PHASE.md` and `frontend/next/NEXT-PHASE.md`.
- Saved `JobPortal-phase9-task1.patch`, `JobPortal-phase10a-tasks3-10.patch` and `JobPortal-react-exit.patch` (separate delivery references; task documentation and changed-file inventory checked).
- AIEngine saved `00_AIEngine_Master_Roadmap.md`, `00-AIEngine-roadmap.patch`, `02_Laravel_React_Integration.md`, `03_DeepSeek_Implementations.md`, `05_Qdrant_Implementations.md`, `06_AI_Security_Evals_Optimization.md`, `07_Agentic_AI_Deployment_LLMOps.md`. These define intended work; GitHub AIEngine had no committed tree at review time.

## Learning references (documentation entry points, not claims of current provider eligibility)

| Subject | Resource |
|---|---|
| Laravel 12 | https://laravel.com/docs/12.x |
| MySQL | https://dev.mysql.com/doc/ |
| React | https://react.dev/learn |
| TanStack Query | https://tanstack.com/query/latest/docs/framework/react/overview |
| Redux Toolkit | https://redux-toolkit.js.org/ |
| Next.js | https://nextjs.org/docs/app |
| Docker | https://docs.docker.com/ |
| Playwright | https://playwright.dev/docs/intro |
| OWASP | https://owasp.org/www-project-top-ten/ |
| FastAPI | https://fastapi.tiangolo.com/ |
| SQLAlchemy | https://docs.sqlalchemy.org/ |
| Qdrant | https://qdrant.tech/documentation/ |
| DeepSeek API | https://api-docs.deepseek.com/ |

Use the version matching the installed dependency. The above links are starting points; verify provider/API behavior, quotas, merchant eligibility and deployment requirements from their current official documentation before activation.

