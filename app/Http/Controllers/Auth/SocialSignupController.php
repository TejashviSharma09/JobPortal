<?php

namespace App\Http\Controllers\Auth;

use App\Http\Requests\RegisterRequest;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class SocialSignupController
{
    private function pending(Request $request): array
    {
        $pending = $request->session()->get('social.signup');
        abort_unless(is_array($pending) && ($pending['expires_at'] ?? 0) > now()->timestamp
            && SocialController::available($pending['provider'] ?? ''), 403);

        return $pending;
    }

    public function email(Request $request)
    {
        $pending = $this->pending($request);

        if ($request->is('spa-auth/*')) return response()->json(['data' => ['provider' => SocialController::label($pending['provider']),
            'verified' => isset($pending['verified_at'], $pending['email']), 'email' => $pending['email'] ?? null]]);
        return view('auth.social-signup-email', ['provider' => SocialController::label($pending['provider'])]);
    }

    public function send(Request $request)
    {
        $pending = $this->pending($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = Str::lower(trim($data['email']));
        // No linking to a local user, even when the provider supplies this email.
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => __('Use a new email, or sign in to link an existing account.')]);
        }
        $challenge = Str::random(64);
        $pending['email'] = $email;
        $pending['challenge'] = hash('sha256', $challenge);
        unset($pending['verified_at']);
        $request->session()->put('social.signup', $pending);

        // Signed AND session-bound. A link opened in another browser cannot
        // validate an attacker-controlled OAuth signup. No account exists yet.
        $url = URL::temporarySignedRoute('social.signup.verify', now()->addMinutes(10), ['challenge' => $challenge]);
        try {
            Mail::raw(__('Open this link in the same browser to verify your JobPortal signup email: :url', ['url' => $url]),
                fn ($message) => $message->to($email)->subject(__('Verify your JobPortal signup')));
        } catch (TransportExceptionInterface) {
            $request->session()->forget('social.signup.challenge');

            if ($request->is('spa-auth/*')) throw ValidationException::withMessages(['email' => __('The verification email could not be sent.')]);
            return back()->withErrors(['email' => __('The verification email could not be sent. Please try again later.')]);
        }

        if ($request->is('spa-auth/*')) return response()->noContent();
        return back()->with('success', __('Check your email in this browser to continue.'));
    }

    public function verify(Request $request, string $challenge)
    {
        $pending = $this->pending($request);
        abort_unless(isset($pending['challenge'], $pending['email'])
            && hash_equals($pending['challenge'], hash('sha256', $challenge)), 403);
        unset($pending['challenge']);
        $pending['verified_at'] = now()->timestamp;
        $request->session()->put('social.signup', $pending);

        return ($pending['spa'] ?? false) ? redirect()->away(\App\Services\Auth\SpaFrontend::url('/social-signup')) : redirect()->route('social.signup.finish');
    }

    public function finish(Request $request)
    {
        $pending = $this->pending($request);
        abort_unless(isset($pending['verified_at'], $pending['email']), 403);

        return view('auth.social-signup-finish', ['email' => $pending['email']]);
    }

    public function store(RegisterRequest $request, SessionSecurity $security)
    {
        $pending = $this->pending($request);
        abort_unless(isset($pending['verified_at'], $pending['email'])
            && hash_equals($pending['email'], $request->validated('email')), 403);

        try {
            $user = DB::transaction(function () use ($request, $pending) {
                if (User::whereRaw('LOWER(email) = ?', [$pending['email']])->exists()) {
                    throw ValidationException::withMessages(['email' => __('Use a new email, or sign in to link an existing account.')]);
                }
                $user = User::create([
                    'name' => $request->validated('name'),
                    'email' => $pending['email'],
                    'password' => Hash::make($request->validated('password')),
                ]);
                $locale = $request->session()->get('locale');
                $timezone = $request->session()->get('display_timezone');
                $user->forceFill([
                    'locale' => \App\Services\Localization::validLocale($locale) ? $locale : null,
                    'timezone' => \App\Services\Localization::validTimezone($timezone) ? $timezone : null,
                ]);
                $user->markEmailAsVerified();
                $account = new SocialAccount;
                $account->forceFill(['user_id' => $user->id, 'provider' => $pending['provider'],
                    'provider_user_id' => $pending['subject']])->saveOrFail();
                Password::broker()->deleteToken($user);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            $request->session()->forget('social.signup');

            if ($request->is('spa-auth/*')) throw ValidationException::withMessages(['email' => __('Account already exists.')]);
            return redirect()->route('register')->withErrors(['social' => __('Account already exists. Sign in to link your account.')]);
        }

        $security->login($request, $user);
        event(new \Illuminate\Auth\Events\Registered($user));

        if ($request->is('spa-auth/*')) return response()->noContent();
        return redirect()->route('jobs.index');
    }
}
