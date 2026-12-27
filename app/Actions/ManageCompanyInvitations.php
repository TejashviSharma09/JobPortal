<?php

namespace App\Actions;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Events\CommittedEvents;
use App\Events\CompanyInvitationCreated;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ManageCompanyInvitations
{
    public function invite(User $actor, Company $company, string $email, MembershipRole $role): CompanyInvitation
    {
        return DB::transaction(function () use ($actor, $company, $email, $role) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageRecruiters', $company);
            Gate::forUser($actor)->authorize('assignRole', [$company, $role]);

            if ($company->memberships()->whereHas('user', fn ($user) => $user->where('email', $email))->exists()) {
                throw ValidationException::withMessages(['email' => __('This account already has a membership.')]);
            }

            $key = CompanyInvitation::emailKey($email);
            $previous = $company->invitations()->where('pending_key', $key)->lockForUpdate()->first();
            if ($previous?->isPending()) {
                throw ValidationException::withMessages(['email' => __('A pending invitation already exists. Revoke it before issuing another.')]);
            }
            if ($previous) {
                $previous->pending_key = null;
                $this->save($previous);
            }

            if ($company->invitations()->pending()->count() >= 100) {
                throw ValidationException::withMessages(['email' => __('This company has reached the pending invitation limit.')]);
            }

            $invitation = $company->invitations()->make();
            $invitation->forceFill([
                'invited_by' => $actor->id, 'email' => $email,
                'email_key' => $key, 'pending_key' => $key, 'role' => $role,
                'expires_at' => now()->addDays(7),
            ]);
            $this->save($invitation);
            AuditTrail::record($actor, $company->id, 'invitation.created', 'invitation', $invitation->id, ['role' => $role->value]);
            CommittedEvents::dispatch(new CompanyInvitationCreated($invitation->id));

            return $invitation;
        });
    }

    public function revoke(User $actor, Company $company, string $id): void
    {
        DB::transaction(function () use ($actor, $company, $id) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageRecruiters', $company);
            $invite = $company->invitations()->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('assignRole', [$company, $invite->role]);
            if (!$invite->isPending()) {
                throw ValidationException::withMessages(['invitation' => __('This invitation is no longer pending.')]);
            }

            $invite->revoked_at = now();
            $invite->revoked_by = $actor->id;
            $invite->pending_key = null;
            $this->save($invite);
            AuditTrail::record($actor, $company->id, 'invitation.revoked', 'invitation', $invite->id);
        });
    }

    public function accept(User $recipient, CompanyInvitation $invitation): void
    {
        DB::transaction(function () use ($recipient, $invitation) {
            // Same company-first serialization as membership provisioning and changes.
            $company = Company::query()->lockForUpdate()->findOrFail($invitation->company_id);
            $invite = $company->invitations()->lockForUpdate()->findOrFail($invitation->id);
            // Lock both identities in a stable order (including concurrent email changes).
            $identities = User::query()->whereKey([$recipient->id, $invite->invited_by])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $recipient = $identities->get($recipient->id);
            $inviter = $identities->get($invite->invited_by);
            abort_unless($recipient && $inviter, 403);

            abort_unless($recipient->hasVerifiedEmail() && hash_equals($invite->email, $recipient->email), 403);
            if (!$invite->isPending()) {
                throw ValidationException::withMessages(['invitation' => __('This invitation is no longer pending.')]);
            }

            // A suspended/demoted inviter cannot grant their old permissions.
            abort_unless(Gate::forUser($inviter)->allows('manageRecruiters', $company)
                && Gate::forUser($inviter)->allows('assignRole', [$company, $invite->role]), 403);

            if ($company->memberships()->where('user_id', $recipient->id)->exists()) {
                throw ValidationException::withMessages(['invitation' => __('You already have a membership. Contact the company administrator.')]);
            }

            $membership = $company->memberships()->make();
            $membership->user()->associate($recipient);
            $membership->role = $invite->role;
            $membership->status = MembershipStatus::Active;
            if (!$membership->saveOrFail()) {
                throw new RuntimeException('Membership could not be saved.');
            }

            $invite->accepted_by = $recipient->id;
            $invite->accepted_at = now();
            $invite->pending_key = null;
            $this->save($invite);
            AuditTrail::record($recipient, $company->id, 'invitation.accepted', 'invitation', $invite->id, ['membership_id' => $membership->id, 'role' => $invite->role->value]);
        });
    }

    private function save(CompanyInvitation $invitation): void
    {
        if (!$invitation->saveOrFail()) {
            throw new RuntimeException('Invitation could not be saved.');
        }
    }
}
