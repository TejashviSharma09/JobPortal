# Phase 6 Task 2 — Company and recruiter management

Base: main commit `8a8a315` (Phase 6 Task 1, including the updated test database setup).

## Scope

- Reused company creation/profile editing, tenant selection, owner/admin/recruiter/viewer permissions, role changes and suspension. The earlier explicitly confirmed direct provisioning workflow is retained for compatibility (not the invitation workflow).
- Company invitation records: exact recipient email, role, inviter, seven-day expiry, acceptance/revocation attribution and mail delivery state. A nullable unique pending key prevents duplicate current invitations; expired invitations are retired when a new one is issued. Maximum 100 pending invitations per company; route throttling also applies.
- Existing or newly registered verified users can visit **Company Invitations** in the user menu. Emails contain a generic link to this inbox, not a bearer secret. Exact address matching is case-sensitive (including plus aliases) to avoid database-collation-based account confusion. The company admin must enter the recipient's exact account address.
- Only owners can invite admins; owners and active admins can invite recruiters/viewers. No invitation may grant owner status. Active roles, recipient verification, expiry and company scope are rechecked at acceptance. The company row and relevant identities are locked; membership creation and invitation consumption commit together. A stale invitation cannot elevate an existing or suspended membership. A viewer can accept but has no recruitment dashboard access under existing policies.
- Owners/admins manage invitations from Members. To resend an unsuccessful email, revoke the pending invitation and issue a new one. The original remains in the history.
- Dedicated recruiter dashboard reuses existing company count and application query services, with paginated recent applications. Owners/admins retain management links; recruiters do not. Detailed analytics and platform company verification remain Task 7.
- Post-commit event and scalar job are dispatched to the existing `notifications` queue. Delivery reuses the Phase 5 mailer allowlist and claim/lease approach. No new queue, Redis, Horizon or worker configuration. Delivered invitations are not mailed again on job replay; a crash between external mail acceptance and updating the database can cause duplicate email, as with Phase 5 confirmation mail. The generic email does not itself grant access, including if a revoke overlaps transport send.
- Existing `RECRUITMENT_CONFIRMATION_MAILER` is reused for both types of recruitment mail. Configure an approved real transport in production, not array or log. Ensure `APP_URL` is the canonical deployment URL, and restart/terminate workers per the existing Phase 5 deployment procedure. Async dispatch failure leaves a valid inbox invitation; an administrator can revoke and reissue it.

## Local verification

```bash
php artisan migrate
php artisan event:list
php artisan test --filter=CompanyInvitationTest
php artisan test --filter=RecruitmentEssentialsTest
php artisan test --filter=RecruitmentDatabaseQueueTest
php artisan test
```

Confirm `CompanyInvitationCreated` maps to `NotifyCompanyInvitationCreated` exactly once. Test real mail with the existing configured worker/transport in a non-production environment before rollout. Verify invitation acceptance, revoked/expired rejection, role restrictions, company isolation, queue replay, rollback and a cross-tenant dashboard denial.

The patch was authored without PHP/Composer available; execute the feature suite before merging. Back up before migration; rolling back deletes invitation history but does not undo memberships already accepted.
