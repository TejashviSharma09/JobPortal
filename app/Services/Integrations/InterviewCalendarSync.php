<?php

namespace App\Services\Integrations;

use App\Enums\InterviewStatus;
use App\Exceptions\CalendarIntegrationException;
use App\Models\GoogleCalendarConnection;
use App\Models\Interview;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class InterviewCalendarSync
{
    public static function allowed(User $user, Interview $interview): bool
    {
        return $user->hasVerifiedEmail() && (int) $interview->interviewer_id === (int) $user->id
            && ($application = $interview->application()->first()) !== null
            && Gate::forUser($user)->allows('viewRecruitmentDetails', $application);
    }

    public static function connection(User $user): ?GoogleCalendarConnection
    {
        $connection = GoogleCalendarConnection::find($user->id);
        return $connection && $connection->refresh_token && $connection->auth_version === (int) $user->auth_version
            ? $connection : null;
    }

    public static function lock(int $userId)
    {
        return Cache::store(config('recruitment.coordination_store'))->lock('calendar:user:'.$userId, 90);
    }

    // Explicitly opt in one scheduled interview and preserve its event ID.
    public function request(User $user, Interview $interview): void
    {
        abort_unless(GoogleCalendarClient::enabled() && self::allowed($user, $interview) && self::connection($user), 403);
        DB::transaction(function () use ($user, $interview) {
            $interview = Interview::query()->lockForUpdate()->findOrFail($interview->id);
            abort_unless(self::allowed($user, $interview), 403);
            $existing = DB::table('interview_calendar_syncs')->where('interview_id', $interview->id)->lockForUpdate()->first();
            if (!$existing) {
                abort_unless($interview->status === InterviewStatus::Scheduled, 409);
                DB::table('interview_calendar_syncs')->insert([
                    'interview_id' => $interview->id, 'user_id' => $user->id,
                    'event_id' => 'jp'.str_replace('-', '', (string) Str::uuid()),
                    'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                abort_unless((int) $existing->user_id === (int) $user->id, 403);
                DB::table('interview_calendar_syncs')->where('interview_id', $interview->id)
                    ->update(['next_attempt_at' => now(), 'attempts' => 0, 'last_error' => null, 'updated_at' => now()]);
            }
        });
    }

    // Called inside an existing interview mutation. Only opted-in interviews
    // get a sync record; no network calls in the domain transaction.
    public static function changed(Interview $interview): void
    {
        DB::table('interview_calendar_syncs')->where('interview_id', $interview->id)
            ->update(['next_attempt_at' => now(), 'attempts' => 0, 'last_error' => null, 'updated_at' => now()]);
    }

    public function run(int $interviewId, GoogleCalendarClient $client): void
    {
        if (!GoogleCalendarClient::enabled()) return;
        $row = DB::table('interview_calendar_syncs')->where('interview_id', $interviewId)
            ->where('next_attempt_at', '<=', now())->first();
        if (!$row) return;
        $lock = self::lock((int) $row->user_id);
        if (!$lock->get()) return; // scheduler retries due work
        try {
            $row = DB::table('interview_calendar_syncs')->where('interview_id', $interviewId)
                ->where('next_attempt_at', '<=', now())->first();
            if (!$row) return;
            $interview = Interview::find($interviewId);
            $user = User::find($row->user_id);
            $connection = $user ? self::connection($user) : null;
            if (!$interview || !$user || !self::allowed($user, $interview) || !$connection) {
                DB::table('interview_calendar_syncs')->where('interview_id', $interviewId)
                    ->update(['next_attempt_at' => null, 'last_error' => 'authorization_or_connection_required', 'updated_at' => now()]);
                return;
            }
            $attempt = (int) $row->attempts + 1;
            try {
                $client->synchronize($interview, $row->event_id, $connection);
                $updates = ['synced_revision' => $interview->revision, 'attempts' => 0,
                    'last_error' => null, 'next_attempt_at' => null];
            } catch (CalendarIntegrationException $exception) {
                $updates = ['attempts' => $attempt, 'last_error' => $exception->reason,
                    'next_attempt_at' => $attempt >= 5 || in_array($exception->reason,
                        ['reconnect_required', 'event_identity_mismatch', 'invalid_grant_response'], true)
                        ? null : now()->addSeconds(60 * (2 ** ($attempt - 1)))];
            }
            // Do not erase work for a new revision committed during HTTP I/O.
            DB::transaction(function () use ($interview, $updates, $interviewId) {
                $current = Interview::query()->lockForUpdate()->find($interviewId);
                if ($current && $current->revision === $interview->revision) {
                    DB::table('interview_calendar_syncs')->where('interview_id', $interviewId)
                        ->update($updates + ['updated_at' => now()]);
                }
            });
        } finally {
            $lock->release();
        }
    }
}
