<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\CalendarIntegrationException;
use App\Models\GoogleCalendarConnection;
use App\Models\Interview;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use App\Services\Integrations\GoogleCalendarClient;
use App\Services\Integrations\InterviewCalendarSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CalendarIntegrationController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $connected = InterviewCalendarSync::connection($user) !== null;
        $hasConnection = GoogleCalendarConnection::whereKey($user->id)->whereNotNull('refresh_token')->exists();
        $enabled = GoogleCalendarClient::enabled();
        $interviews = Interview::query()->where('interviewer_id', $user->id)
            ->whereHas('application', fn ($application) => $application->where('user_id', '!=', $user->id)
                ->whereHas('job', fn ($job) => $job->tenantResolved()->whereHas('company.memberships',
                    fn ($membership) => $membership->recruiting()->where('user_id', $user->id))))
            ->where(fn ($query) => $query->scheduled()->orWhereIn('id', DB::table('interview_calendar_syncs')
                ->where('user_id', $user->id)->select('interview_id')))
            ->latest('id')->limit(50)->get();
        $syncs = DB::table('interview_calendar_syncs')->where('user_id', $user->id)
            ->whereIn('interview_id', $interviews->pluck('id'))->get()->keyBy('interview_id');
        return view('security.calendar', compact('connected', 'hasConnection', 'enabled', 'interviews', 'syncs'));
    }

    public function connect(Request $request, GoogleCalendarClient $client)
    {
        abort_unless(GoogleCalendarClient::enabled(), 404);
        $state = Str::random(64);
        $verifier = Str::random(64);
        $request->session()->put('calendar.intent', [
            'state' => $state, 'verifier' => $verifier, 'user_id' => (int) $request->user()->id,
            'auth_version' => (int) $request->user()->auth_version, 'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
        return redirect()->away($client->authorizationUrl($state, $verifier));
    }

    public function callback(Request $request, GoogleCalendarClient $client, SessionSecurity $security)
    {
        $intent = $request->session()->pull('calendar.intent');
        $state = $request->query('state');
        $code = $request->query('code');
        abort_unless(GoogleCalendarClient::enabled() && is_array($intent)
            && is_string($state) && hash_equals($intent['state'], $state)
            && $intent['user_id'] === (int) $request->user()->id
            && $intent['auth_version'] === (int) $request->user()->auth_version
            && $intent['expires_at'] >= now()->timestamp, 403);
        if ($request->has('error') || !is_string($code) || $code === '' || strlen($code) > 4096) {
            return to_route('security.calendar.index')->withErrors(['calendar' => __('Calendar authorization was not completed.')]);
        }
        $lock = InterviewCalendarSync::lock($intent['user_id']);
        abort_unless($lock->get(), 409);
        try {
            $tokens = $client->exchange($code, $intent['verifier']);
            DB::transaction(function () use ($request, $security, $intent, $tokens) {
                $user = User::query()->lockForUpdate()->findOrFail($intent['user_id']);
                abort_unless($security->matches($request, $user) && $user->hasVerifiedEmail()
                    && $intent['auth_version'] === (int) $user->auth_version, 403);
                $connection = GoogleCalendarConnection::find($user->id) ?? new GoogleCalendarConnection;
                if ($connection->exists && !hash_equals($connection->subject_hash, $tokens['subject_hash'])) {
                    throw new CalendarIntegrationException('different_calendar_account');
                }
                $connection->forceFill($tokens + ['user_id' => $user->id, 'auth_version' => $user->auth_version])->saveOrFail();
                DB::table('interview_calendar_syncs')->where('user_id', $user->id)
                    ->update(['next_attempt_at' => now(), 'attempts' => 0, 'last_error' => null, 'updated_at' => now()]);
            });
        } catch (CalendarIntegrationException $exception) {
            return to_route('security.calendar.index')->withErrors(['calendar' => $exception->reason === 'different_calendar_account'
                ? __('Reconnect the original Google calendar account.') : __('Calendar authorization failed. Please try again.')]);
        } finally {
            $lock->release();
        }

        return to_route('security.calendar.index')->with('success', __('Calendar connected.'));
    }

    public function disconnect(Request $request, SessionSecurity $security)
    {
        $id = (int) $request->user()->id;
        $request->session()->forget('calendar.intent');
        $lock = InterviewCalendarSync::lock($id);
        abort_unless($lock->get(), 409);
        try {
            DB::transaction(function () use ($request, $security, $id) {
                $user = User::query()->lockForUpdate()->findOrFail($id);
                abort_unless($security->matches($request, $user), 403);
                $connection = GoogleCalendarConnection::find($id);
                $connection?->forceFill(['access_token' => null, 'refresh_token' => null, 'expires_at' => null])->saveOrFail();
                DB::table('interview_calendar_syncs')->where('user_id', $id)
                    ->update(['next_attempt_at' => null, 'last_error' => 'disconnected', 'updated_at' => now()]);
            });
        } finally {
            $lock->release();
        }
        return to_route('security.calendar.index')->with('success', __('Calendar disconnected locally.'));
    }

    public function sync(Request $request, Interview $interview, InterviewCalendarSync $sync)
    {
        $sync->request($request->user(), $interview);
        return to_route('security.calendar.index')->with('success', __('Calendar synchronization queued.'));
    }
}
