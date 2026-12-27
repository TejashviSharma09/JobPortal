<?php

namespace Tests\Feature;

use App\Actions\ManageCompanyInvitations;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Jobs\SendCompanyInvitation;
use App\Mail\CompanyInvitationMail;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\RecruitmentNotificationDelivery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\FreshDatabase;
use Tests\TestCase;

class CompanyInvitationTest extends TestCase
{
    use FreshDatabase;

    private function member(Company $company, string $role, string $status = 'active'): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user->id, compact('role', 'status'));

        return $user;
    }

    private function invite(User $actor, Company $company, string $email, MembershipRole $role = MembershipRole::Recruiter): CompanyInvitation
    {
        return app(ManageCompanyInvitations::class)->invite($actor, $company, $email, $role);
    }

    public function test_invite_to_unregistered_address_requires_exact_verified_recipient_and_acceptance(): void
    {
        $this->withoutVite();
        Queue::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $email = 'new-recruiter@example.test';
        $this->actingAs($owner)->post(route('company-invitations.store', $company), [
            'email' => $email, 'role' => 'recruiter', 'status' => 'active', 'invited_by' => 999999,
        ])->assertRedirect(route('company-invitations.index', $company));

        $invite = $company->invitations()->sole();
        $this->assertSame($owner->id, $invite->invited_by);
        $this->assertSame(MembershipRole::Recruiter, $invite->role);
        $this->assertTrue($invite->isPending());
        Queue::assertPushedOn('notifications', SendCompanyInvitation::class, fn ($job) => $job->invitationId === $invite->id);
        $this->assertSame(1, $company->memberships()->count());

        $recipient = User::factory()->unverified()->create(['email' => $email]);
        $accept = route('my-company-invitations.accept', $invite);
        $this->actingAs($recipient)->post($accept)->assertRedirect(route('verification.notice'));
        $recipient->markEmailAsVerified();
        $other = User::factory()->create();
        $this->actingAs($other)->get(route('my-company-invitations.index'))->assertOk()->assertDontSee($company->name);
        $this->post($accept)->assertForbidden();

        $this->actingAs($recipient)->get(route('my-company-invitations.index'))->assertOk()->assertSee($company->name);
        $this->get(route('recruiter-dashboard.show', $company))->assertForbidden();
        $this->post($accept, ['role' => 'owner', 'company_id' => 999999])->assertRedirect(route('my-company-invitations.index'));
        $member = $company->memberships()->where('user_id', $recipient->id)->sole();
        $this->assertSame(MembershipRole::Recruiter, $member->role);
        $this->assertSame(MembershipStatus::Active, $member->status);
        $invite->refresh();
        $this->assertEquals($recipient->id, $invite->accepted_by);
        $this->assertNotNull($invite->accepted_at);
        $this->assertNull($invite->pending_key);
        $this->postJson($accept)->assertUnprocessable();
        $this->assertSame(2, $company->memberships()->count());
        $this->get(route('recruiter-dashboard.show', $company))->assertOk();
    }

    public function test_only_authorized_roles_can_invite_and_revoke_within_their_company(): void
    {
        Queue::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $admin = $this->member($company, 'admin');
        $recruiter = $this->member($company, 'recruiter');
        $suspended = $this->member($company, 'admin', 'suspended');
        $viewer = $this->member($company, 'viewer');
        $foreign = $this->member(Company::factory()->create(), 'owner');
        $data = ['email' => 'invite@example.test', 'role' => 'recruiter'];

        foreach ([$recruiter, $suspended, $viewer, $foreign] as $actor) {
            $this->actingAs($actor)->get(route('company-invitations.index', $company))->assertForbidden();
            $this->postJson(route('company-invitations.store', $company), $data)->assertForbidden();
        }
        $this->actingAs($admin)->postJson(route('company-invitations.store', $company), array_replace($data, ['role' => 'admin']))->assertForbidden();
        $this->actingAs($owner)->postJson(route('company-invitations.store', $company), array_replace($data, ['role' => 'owner']))->assertForbidden();
        $invite = $this->invite($owner, $company, $data['email'], MembershipRole::Admin);
        $this->actingAs($admin)->deleteJson(route('company-invitations.destroy', [$company, $invite->id]))->assertForbidden();
        $foreignCompany = Company::factory()->create();
        $foreignOwner = $this->member($foreignCompany, 'owner');
        $foreignInvite = $this->invite($foreignOwner, $foreignCompany, 'foreign@example.test');
        $this->actingAs($owner)->deleteJson(route('company-invitations.destroy', [$company, $foreignInvite->id]))->assertNotFound();
        $this->delete(route('company-invitations.destroy', [$company, $invite->id]))->assertRedirect();
        $this->assertNotNull($invite->fresh()->revoked_at);
        $this->assertEquals($owner->id, $invite->fresh()->revoked_by);
        $this->assertTrue($foreignInvite->fresh()->isPending());
    }

    public function test_duplicate_expired_revoked_and_existing_membership_invites_do_not_grant_access(): void
    {
        Queue::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $company, $recipient->email);

        $this->actingAs($owner)->postJson(route('company-invitations.store', $company), [
            'email' => $recipient->email, 'role' => 'recruiter',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->travel(8)->days();
        $this->actingAs($recipient)->postJson(route('my-company-invitations.accept', $invite))->assertUnprocessable();
        $newInvite = $this->invite($owner, $company, $recipient->email);
        $this->assertNull($invite->fresh()->pending_key);
        $this->assertNotSame($invite->id, $newInvite->id);
        $this->actingAs($owner)->delete(route('company-invitations.destroy', [$company, $newInvite->id]))->assertRedirect();
        $this->actingAs($recipient)->postJson(route('my-company-invitations.accept', $newInvite))->assertUnprocessable();

        $third = $this->invite($owner, $company, $recipient->email);
        $company->users()->attach($recipient, ['role' => 'viewer', 'status' => 'suspended']);
        $this->postJson(route('my-company-invitations.accept', $third))->assertUnprocessable();
        $membership = $company->memberships()->where('user_id', $recipient->id)->sole();
        $this->assertSame(MembershipRole::Viewer, $membership->role);
        $this->assertSame(MembershipStatus::Suspended, $membership->status);
    }

    public function test_live_inviter_permissions_and_current_verified_address_are_required(): void
    {
        Queue::fake();
        $company = Company::factory()->create();
        $admin = $this->member($company, 'admin');
        $recipient = User::factory()->create();
        $invite = $this->invite($admin, $company, $recipient->email);
        $company->memberships()->where('user_id', $admin->id)->update(['status' => 'suspended']);
        $this->actingAs($recipient)->postJson(route('my-company-invitations.accept', $invite))->assertForbidden();

        $company->memberships()->where('user_id', $admin->id)->update(['status' => 'active']);
        $recipient->update(['email' => 'changed@example.test']);
        $recipient->markEmailAsVerified();
        $this->actingAs($recipient)->postJson(route('my-company-invitations.accept', $invite))->assertForbidden();
        $this->assertFalse($company->memberships()->where('user_id', $recipient->id)->exists());
        $this->assertNull($invite->fresh()->accepted_at);
    }

    public function test_acceptance_rolls_back_membership_if_invitation_write_fails(): void
    {
        Queue::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $recipient = User::factory()->create();
        $invite = $this->invite($owner, $company, $recipient->email);
        CompanyInvitation::updating(function (CompanyInvitation $record): void {
            if ($record->isDirty('accepted_at')) {
                throw new RuntimeException('Simulated invitation write failure.');
            }
        });

        try {
            app(ManageCompanyInvitations::class)->accept($recipient, $invite);
            $this->fail('Acceptance should roll back.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated invitation write failure.', $exception->getMessage());
        }
        $this->assertFalse($company->memberships()->where('user_id', $recipient->id)->exists());
        $this->assertTrue($invite->fresh()->isPending());
    }

    public function test_rollback_discards_invitation_and_queued_side_effect(): void
    {
        Queue::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        DB::beginTransaction();
        try {
            $this->invite($owner, $company, 'rollback@example.test');
            Queue::assertNothingPushed();
        } finally {
            DB::rollBack();
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('company_invitations', 0);
    }

    public function test_database_worker_delivers_once_and_rechecks_revocation(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => null,
            'queue.connections.database.after_commit' => true,
            'queue.connections.database.retry_after' => 150,
            'recruitment.confirmation_mailer' => 'array',
        ]);
        Mail::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $invite = $this->invite($owner, $company, 'invited@example.test');
        $this->assertDatabaseCount('jobs', 1);
        $this->assertStringNotContainsString($invite->email, DB::table('jobs')->sole()->payload);
        Mail::assertNothingSent();

        Artisan::call('queue:work', [
            'connection' => 'database', '--queue' => 'notifications', '--once' => true,
            '--sleep' => 0, '--timeout' => 75, '--tries' => 5,
        ]);
        Mail::assertSent(CompanyInvitationMail::class, fn ($mail) => $mail->hasTo($invite->email));
        $this->assertNotNull($invite->fresh()->mail_sent_at);
        (new SendCompanyInvitation($invite->id))->handle(app(RecruitmentNotificationDelivery::class));
        Mail::assertSentCount(1);

        $revoked = $this->invite($owner, $company, 'revoked@example.test');
        app(ManageCompanyInvitations::class)->revoke($owner, $company, (string) $revoked->id);
        (new SendCompanyInvitation($revoked->id))->handle(app(RecruitmentNotificationDelivery::class));
        $this->assertNull($revoked->fresh()->mail_sent_at);
        Mail::assertSentCount(1);

        $admin = $this->member($company, 'admin');
        $stale = $this->invite($admin, $company, 'stale@example.test');
        $company->memberships()->where('user_id', $admin->id)->update(['status' => 'suspended']);
        (new SendCompanyInvitation($stale->id))->handle(app(RecruitmentNotificationDelivery::class));
        $this->assertNull($stale->fresh()->mail_sent_at);
        Mail::assertSentCount(1);
    }

    public function test_mail_failure_releases_claim_and_blocks_logging_transport(): void
    {
        Queue::fake();
        Mail::fake();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $invite = $this->invite($owner, $company, 'retry@example.test');
        config(['recruitment.confirmation_mailer' => 'log']);
        try {
            (new SendCompanyInvitation($invite->id))->handle(app(RecruitmentNotificationDelivery::class));
            $this->fail('Logging mail transport must be denied.');
        } catch (RuntimeException $error) {
            $this->assertSame('Company invitation notification failed.', $error->getMessage());
        }
        $this->assertNull($invite->fresh()->mail_claim_token);
        $this->assertNull($invite->fresh()->mail_sent_at);
        Mail::assertNothingSent();

        config(['recruitment.confirmation_mailer' => 'array']);
        (new SendCompanyInvitation($invite->id))->handle(app(RecruitmentNotificationDelivery::class));
        Mail::assertSentCount(1);
        $this->assertNotNull($invite->fresh()->mail_sent_at);
    }

    public function test_dashboard_reuses_tenant_counts_and_only_active_recruitment_members_can_access(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create();
        $owner = $this->member($company, 'owner');
        $recruiter = $this->member($company, 'recruiter');
        $viewer = $this->member($company, 'viewer');
        $suspended = $this->member($company, 'recruiter', 'suspended');
        $foreign = $this->member(Company::factory()->create(), 'owner');
        $job = Job::factory()->create(['company_id' => $company->id, 'employer_id' => null, 'title' => 'Our unique job']);
        JobApplication::factory()->for($job)->create();
        $unrelated = Job::factory()->create(['title' => 'Private foreign job title']);
        JobApplication::factory()->for($unrelated)->create();

        $url = route('recruiter-dashboard.show', $company);
        foreach ([$owner, $recruiter] as $member) {
            $response = $this->actingAs($member)->get($url)->assertOk()->assertSee('Our unique job')->assertDontSee('Private foreign job title');
            $this->assertSame(1, $response->viewData('counts')['jobs']);
            $this->assertSame(1, $response->viewData('counts')['applications']);
            $this->assertSame(1, $response->viewData('applications')->total());
        }
        foreach ([$viewer, $suspended, $foreign] as $denied) {
            $this->actingAs($denied)->get($url)->assertForbidden();
        }
    }
}
