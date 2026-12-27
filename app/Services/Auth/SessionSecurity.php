<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class SessionSecurity
{
    public const VERSION = 'auth.account_version';
    public const MFA_USER = 'auth.mfa_user';
    public const PENDING = 'auth.pending_two_factor';
    public const SETUP = 'auth.two_factor_setup';

    public function beginChallenge(Request $request, User $user): void
    {
        if (!$user->twoFactorEnabled()) {
            throw new LogicException('A confirmed factor is required.');
        }
        $request->session()->regenerate(true);
        $request->session()->forget([self::VERSION, self::MFA_USER, self::SETUP, 'auth.password_confirmed_at', 'calendar.intent', 'social.intent', 'social.signup', 'state', 'code_verifier']);
        $request->session()->put(self::PENDING, [
            'user_id' => (int) $user->id,
            'version' => (int) $user->auth_version,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
    }

    public static function guard(): SessionGuard
    {
        return Auth::guard('web');
    }

    // Call only after full authentication, or a committed security change in
    // the already-authenticated, recently confirmed session.
    public function mark(Request $request, User $user): void
    {
        $request->session()->put(self::VERSION, (int) $user->auth_version);
        $request->session()->forget([self::PENDING, self::MFA_USER, self::SETUP, 'partner.consent', 'authToken', 'authRequest', 'calendar.intent', 'social.intent', 'social.signup', 'state', 'code_verifier']);
        if ($user->twoFactorEnabled()) {
            $request->session()->put(self::MFA_USER, (int) $user->id);
        }
    }

    public function login(Request $request, User $user, bool $remember = false, bool $mfaVerified = false): void
    {
        if ($user->twoFactorEnabled() && !$mfaVerified) {
            throw new LogicException('A two-factor challenge must be completed before login.');
        }

        self::guard()->login($user, $remember && !$user->twoFactorEnabled());
        $request->session()->regenerate(true);
        $request->session()->forget('auth.password_confirmed_at');
        $this->mark($request, $user);
    }

    public function matches(Request $request, User $user): bool
    {
        return $request->session()->get(self::VERSION, 0) === (int) $user->auth_version
            && (!$user->twoFactorEnabled()
                || $request->session()->get(self::MFA_USER) === (int) $user->id);
    }

    // Caller must hold the user row lock in a transaction. The version is
    // the authoritative revocation mechanism for every session driver.
    public function revoke(User $user, ?string $keepSessionId = null): void
    {
        // A password reset or session revocation must also invalidate an
        // unconfirmed enrollment whose setup secret may have been exposed.
        if (!$user->twoFactorEnabled()) {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_setup_expires_at' => null,
                'two_factor_last_step' => null,
            ]);
        }

        $user->forceFill([
            'auth_version' => (int) $user->auth_version + 1,
            'remember_token' => Str::random(60),
        ])->saveOrFail();

        app(AccountTokens::class)->revokeAll($user);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)
                ->when($keepSessionId !== null, fn ($query) => $query->where('id', '!=', $keepSessionId))
                ->delete();
        }
    }

    public function keepCurrent(Request $request, User $user): void
    {
        self::guard()->setUser($user);
        Cookie::queue(Cookie::forget(self::guard()->getRecallerName()));
        $request->session()->regenerate(true);
        $this->mark($request, $user);

        // The sensitive operation required a recent password. Do not extend
        // that confirmation by performing account-management operations.
    }
}
