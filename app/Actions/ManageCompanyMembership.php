<?php

namespace App\Actions;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageCompanyMembership
{
    public function provision(User $actor, Company $company, string $email, MembershipRole $role): void
    {
        DB::transaction(function () use ($actor, $company, $email, $role) {
            // All membership mutations in this workflow lock the tenant first.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageRecruiters', $company);
            Gate::forUser($actor)->authorize('assignRole', [$company, $role]);

            $target = User::query()->where('email', $email)->lockForUpdate()->first();
            if (!$target || !$target->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['email' => __('Select an existing verified account.')]);
            }

            if ($target->id === $actor->id || $company->memberships()->where('user_id', $target->id)->exists()) {
                throw ValidationException::withMessages(['email' => __('This account already has a membership. Manage it in the list.')]);
            }

            $membership = $company->memberships()->make();
            $membership->user()->associate($target);
            $membership->role = $role;
            $membership->status = MembershipStatus::Active;
            if (!$membership->saveOrFail()) {
                throw new \RuntimeException('Membership could not be saved.');
            }
            AuditTrail::record($actor, $company->id, 'membership.created', 'membership', $membership->id,
                ['role' => $role->value, 'status' => MembershipStatus::Active->value]);
        });
    }

    public function update(User $actor, Company $company, int $memberId, MembershipRole $role, MembershipStatus $status): void
    {
        DB::transaction(function () use ($actor, $company, $memberId, $role, $status) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageRecruiters', $company);
            $member = $company->memberships()->lockForUpdate()->findOrFail($memberId);

            // Check both existing and requested role; never target self or any owner.
            Gate::forUser($actor)->authorize('manageMember', [$company, $member]);
            Gate::forUser($actor)->authorize('assignRole', [$company, $role]);

            if (!in_array($status, [MembershipStatus::Active, MembershipStatus::Suspended], true)) {
                throw ValidationException::withMessages(['status' => __('Invalid membership status.')]);
            }

            if ($status === MembershipStatus::Active
                && !User::query()->lockForUpdate()->findOrFail($member->user_id)->hasVerifiedEmail()) {
                throw ValidationException::withMessages(['status' => __('Only a verified account can be activated.')]);
            }

            $previous = ['role' => $member->role->value, 'status' => $member->status->value];
            $member->role = $role;
            $member->status = $status;
            if (!$member->saveOrFail()) {
                throw new \RuntimeException('Membership could not be saved.');
            }
            if ($member->wasChanged(['role', 'status'])) {
                AuditTrail::record($actor, $company->id, 'membership.updated', 'membership', $member->id,
                    ['previous' => $previous, 'role' => $role->value, 'status' => $status->value]);
            }
        });
    }
}