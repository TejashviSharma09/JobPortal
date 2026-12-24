# Phase 5 entry gate

Reviewed main: 34c15954fbdabb501f56734d8cd80491b7254866
(Phase-4 Task 4 — Minimal ATS).

## Static review findings and corrections

1. CV cleanup accepted only a single character where a UUID was expected.
   That blocked compensation and reconciliation of generated paths, including
   the duplicate/apply and close/apply race harness. Restore 36-character
   UUID matching while retaining the existing UUID, prefix and reference checks.
2. Reconciliation's processed/failed counters were not incremented, causing
   a misleading success result even with failures. Increment both counters.
   A partial-failure regression verifies that abandoned files are removed,
   referenced files and intents are preserved, and the command fails.
3. JobLifecycleTest loaded the old migration filename. Point it at the actual
   committed migration, 2026_12_24_080423_add_job_lifecycle_to_job_listings.php.

No database migration, dependency, queue, CI configuration, or GitHub write is
introduced. The Phase 4 Task 4 code is present on main. The gate adds one
end-to-end feature test through real web routes and isolated fake disk storage.
It covers login, registration, signed verification, two published company jobs,
search, saved CV selection, direct upload, duplicate rejection, cross-candidate
and cross-company denial, review/shortlist/reject, close, withdraw, private CV
download, persisted history and company-scoped counts.

## Run the gate (disposable environment only)

Use a full clean checkout with Composer dependencies, PHP 8.2+ with PDO SQLite,
PDO MySQL and pcntl (CLI), and an actual MySQL instance reachable via the local
loopback interface. Build frontend assets if required for the existing tests.
Do not run this against production or an existing development DB. If your
checkout has cached config, clear it in that disposable checkout first.

Provision **two empty** MySQL schemas, e.g. jobportal_feature_test and
jobportal_race_test. Give a non-root dedicated user permissions **only** on
these schemas. Configure appropriate character set/collation, and use InnoDB
for transaction and row-lock semantics. Never reuse the feature schema or race
schema without resetting it yourself after reviewing results. The runner
checks effective app environment, connection, schema name, and emptiness
before any test/migration; it refuses MariaDB and never drops databases itself.
Laravel RefreshDatabase can reset tables, which is why dedicated empty
schemas and restricted credentials are mandatory.

From the repo root after applying the patch:

```bash
export JOBPORTAL_PHASE5_GATE=1
export GATE_FEATURE_DB=jobportal_feature_test
export GATE_RACE_DB=jobportal_race_test
export GATE_MYSQL_USER=jobportal_gate
export GATE_MYSQL_PORT=3306
read -rsp 'Dedicated test DB password: ' GATE_MYSQL_PASSWORD; echo
export GATE_MYSQL_PASSWORD
bash tests/Support/phase-five-entry-gate.sh
unset GATE_MYSQL_PASSWORD
```

The runner executes the full SQLite regression suite, full MySQL regression
suite, then migrates the separate empty race DB and runs the existing
real MySQL duplicate-submit and close/apply harness. Any failed command
stops the gate. Review the test summaries and any deliberate engine-specific
skips; an unexpectedly skipped gate test is not a pass. The standalone
harness leaves rows in the race DB for inspection, and cleans temporary CVs.

## Entry evidence checklist

| Gate requirement | Evidence after applying patch | Status at delivery |
|---|---|---|
| Registration/login and tenant authorization | IdentityBaselineTest, AuthenticationTest, TenantRbacTest, PhaseFiveEntryGateTest | Runtime pending |
| Publish/close; search/apply/withdraw; review/shortlist/reject | JobLifecycleTest, ApplicationLifecycleTest, MinimalAtsTest, PhaseFiveEntryGateTest | Runtime pending |
| Database uniqueness and real close/apply concurrency | DatabaseIntegrityTest, QueryEngineeringTest, MySQL contention harness | Runtime pending |
| State history and CV security | ApplicationLifecycleTest, FileStorageTest, RecruitmentEssentialsTest, PhaseFiveEntryGateTest | Runtime pending |
| Two tenants cannot read/write protected data | TenantRbacTest, MinimalAtsTest, PhaseFiveEntryGateTest | Runtime pending |
| Advanced features not required | Deferred by roadmap | Satisfied by scope |

Manual browser smoke: using two isolated test tenants and two candidate
accounts, confirm registration/verification/login, publish and search, upload
or select resume, submit and reject a duplicate, recruiter review/shortlist/
reject, candidate withdrawal and history, closed listing hidden, and foreign
applicant/CV access denied. Check private file retention after withdrawal
and company totals.

Record the exact commit, SQLite/MySQL test summaries, the two PASS messages
from mysql-application-race.php, and smoke outcomes in the phase handoff.
No PHP, Composer or MySQL was available in the review workspace and no CI
checks/runs were reported on main. No runtime gate was executed. Phase 5
must remain blocked until the required results are verified.
