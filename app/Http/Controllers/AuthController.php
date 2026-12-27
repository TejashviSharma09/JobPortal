<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function create()
    {
        return view('auth.create');
    }

    public function store(LoginRequest $request, SessionSecurity $security): RedirectResponse
    {
        $guard = SessionSecurity::guard();
        $credentials = $request->safe()->only('email', 'password');
        $request->session()->forget(SessionSecurity::PENDING);
        $remember = $request->boolean('remember');
        event(new Attempting('web', ['email' => $credentials['email']], $remember));

        // Validate through the configured provider without authenticating:
        // a password-correct MFA account is still a guest.
        if (!$guard->validate($credentials)) {
            return $this->invalid($request);
        }

        $validated = $guard->getLastAttempted();
        $user = DB::transaction(function () use ($guard, $validated, $credentials, $remember) {
            $user = User::query()->lockForUpdate()->find($validated->getAuthIdentifier());
            if (!$user || !hash_equals($validated->getAuthPassword(), $user->getAuthPassword())
                || (int) $validated->auth_version !== (int) $user->auth_version) {
                return null;
            }

            if (config('hashing.rehash_on_login', true)) {
                $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
            }
            // Initialize the remember token under the same lock; a later
            // revocation cannot be overwritten by a stale login's token setup.
            if ($remember && !$user->twoFactorEnabled() && !$user->getRememberToken()) {
                $user->setRememberToken(Str::random(60));
                $user->saveOrFail();
            }

            return $user;
        });

        if (!$user) {
            return $this->invalid($request);
        }

        if ($user->twoFactorEnabled()) {
            $request->session()->regenerate(true);
            $request->session()->forget([SessionSecurity::VERSION, SessionSecurity::MFA_USER, SessionSecurity::SETUP, 'auth.password_confirmed_at']);
            $request->session()->put(SessionSecurity::PENDING, [
                'user_id' => (int) $user->id,
                'version' => (int) $user->auth_version,
                'expires_at' => now()->addMinutes(5)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        $security->login($request, $user, $remember);

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        SessionSecurity::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function invalid(Request $request): RedirectResponse
    {
        // Preserve the failed-auth event without publishing a raw password.
        event(new Failed('web', SessionSecurity::guard()->getLastAttempted(), $request->only('email')));

        return back()->withErrors(['email' => __('Invalid credentials')])
            ->withInput($request->only('email'));
    }
}
