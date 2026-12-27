<?php

namespace App\Services;

use App\Mail\ApplicationConfirmationMail;
use App\Mail\CompanyInvitationMail;
use App\Models\CompanyInvitation;
use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class RecruitmentNotificationDelivery
{
    public function database(User $recipient, Notification $notification, int $applicationId): void
    {
        // Stable primary key for the logical effect, independent of job attempts.
        $this->databaseWithKey($recipient, $notification, $this->key($applicationId, $recipient->id, $notification::class));
    }

    public function databaseWithKey(User $recipient, Notification $notification, string $key): void
    {
        $notification->id = $key;
        if ($recipient->notifications()->whereKey($notification->id)->exists()) {
            return;
        }

        try {
            Notifications::sendNow($recipient, $notification, ['database']);
        } catch (UniqueConstraintViolationException $exception) {
            if (!$recipient->notifications()->whereKey($notification->id)->exists()) {
                throw $exception;
            }
        }
    }

    public function confirmationMail(JobApplication $application, User $candidate): void
    {
        $key = $this->key($application->id, $candidate->id, 'confirmation-mail');
        $token = (string) Str::uuid();

        $claimed = DB::transaction(function () use ($key, $token, $application, $candidate): bool {
            $now = now();
            DB::table('recruitment_mail_deliveries')->upsert([[
                'delivery_key' => $key,
                'application_id' => $application->id,
                'recipient_id' => $candidate->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['delivery_key'], ['delivery_key']);
            $delivery = DB::table('recruitment_mail_deliveries')->where('delivery_key', $key)
                ->lockForUpdate()->first();
            if (!$delivery || $delivery->sent_at !== null) {
                return false;
            }
            if ($delivery->claimed_until && $now->lt($delivery->claimed_until)) {
                throw new RuntimeException('Confirmation delivery is already claimed.');
            }
            DB::table('recruitment_mail_deliveries')->where('delivery_key', $key)->update([
                'claim_token' => $token, 'claimed_until' => $now->copy()->addSeconds(120),
                'updated_at' => $now,
            ]);
            return true;
        });
        if (!$claimed) {
            return;
        }

        $claim = DB::table('recruitment_mail_deliveries')->where('delivery_key', $key)
            ->where('claim_token', $token);
        try {
            // Re-check after claiming; never use a serialized email address.
            $candidate = User::find($candidate->id);
            $application = JobApplication::find($application->id);
            if (!$candidate || !$application || !Gate::forUser($candidate)->allows('viewHistory', $application)) {
                $claim->update(['claim_token' => null, 'claimed_until' => null, 'updated_at' => now()]);
                return;
            }
            Mail::mailer($this->recruitmentMailer())->to($candidate->email)->send((new ApplicationConfirmationMail)->locale($candidate->preferredLocale()));
            // If the process dies after provider acceptance but before this write,
            // retry may deliver another email. The provider has no idempotency key.
            $claim->update([
                'sent_at' => now(), 'claim_token' => null, 'claimed_until' => null, 'updated_at' => now(),
            ]);
        } catch (Throwable) {
            $claim->update(['claim_token' => null, 'claimed_until' => null, 'updated_at' => now()]);
            throw new RuntimeException('Confirmation mail delivery failed.');
        }
    }

    public function companyInvitationMail(int $invitationId): void
    {
        $token = (string) Str::uuid();
        $claimed = DB::transaction(function () use ($invitationId, $token): bool {
            $invitation = CompanyInvitation::query()->lockForUpdate()->find($invitationId);
            if (!$invitation || !$invitation->isPending() || $invitation->mail_sent_at !== null) {
                return false;
            }
            if ($invitation->mail_claimed_until?->isFuture()) {
                throw new RuntimeException('Invitation delivery is already claimed.');
            }
            if (!$invitation->forceFill([
                'mail_claim_token' => $token, 'mail_claimed_until' => now()->addSeconds(120),
            ])->saveOrFail()) {
                throw new RuntimeException('Invitation delivery could not be claimed.');
            }

            return true;
        });
        if (!$claimed) {
            return;
        }

        $claim = CompanyInvitation::query()->whereKey($invitationId)->where('mail_claim_token', $token);
        try {
            // The scalar queue payload never contains recipient email or a bearer secret.
            $invitation = (clone $claim)->first();
            $company = $invitation?->company()->first();
            $inviter = $invitation?->inviter()->first();
            if (!$invitation || !$invitation->isPending() || !$company || !$inviter
                || !Gate::forUser($inviter)->allows('manageRecruiters', $company)
                || !Gate::forUser($inviter)->allows('assignRole', [$company, $invitation->role])) {
                $claim->update(['mail_claim_token' => null, 'mail_claimed_until' => null]);
                return;
            }

            $locale = User::where('email', $invitation->email)->first()?->preferredLocale()
                ?? Localization::defaultLocale();
            Mail::mailer($this->recruitmentMailer())->to($invitation->email)
                ->send((new CompanyInvitationMail)->locale($locale));
            // Like confirmation mail, a crash after provider acceptance but before
            // recording delivery can still cause a duplicate email.
            $claim->update([
                'mail_sent_at' => now(), 'mail_claim_token' => null, 'mail_claimed_until' => null,
            ]);
        } catch (Throwable) {
            $claim->update(['mail_claim_token' => null, 'mail_claimed_until' => null]);
            throw new RuntimeException('Invitation mail delivery failed.');
        }
    }

    private function recruitmentMailer(): string
    {
        $mailer = config('recruitment.confirmation_mailer');
        $transport = config("mail.mailers.{$mailer}.transport");
        // Only a local array sink or an explicitly configured, non-logging transport.
        if (!in_array($transport, ['array', 'smtp', 'ses', 'ses-v2', 'postmark', 'resend', 'sendmail'], true)
            || (app()->isProduction() && $transport === 'array')) {
            throw new RuntimeException('Configure a non-logging recruitment mail transport.');
        }

        return $mailer;
    }

    private function key(int $applicationId, int $recipientId, string $effect): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "jobportal:application:{$applicationId}:recipient:{$recipientId}:{$effect}")->toString();
    }
}
