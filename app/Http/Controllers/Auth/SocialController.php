<?php

namespace App\Http\Controllers\Auth;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

final class SocialController
{
    public const PROVIDERS = ['google', 'github', 'facebook', 'linkedin', 'x'];

    public static function driver(string $provider): string
    {
        return $provider === 'linkedin' ? 'linkedin-openid' : $provider;
    }

    public static function label(string $provider): string
    {
        return match ($provider) {
            'github' => 'GitHub', 'linkedin' => 'LinkedIn', 'x' => 'X / Twitter',
            default => ucfirst($provider),
        };
    }

    public static function available(string $provider): bool
    {
        $driver = self::driver($provider);

        return in_array($provider, self::PROVIDERS, true)
            && filled(config("services.$driver.client_id"))
            && filled(config("services.$driver.client_secret"))
            && filled(config("services.$driver.redirect"));
    }

    public function login(Request $request, string $provider)
    {
        return $this->start($request, $provider, 'login');
    }

    public function signup(Request $request, string $provider)
    {
        return $this->start($request, $provider, 'signup');
    }

    public function link(Request $request, string $provider)
    {
        return $this->start($request, $provider, 'link');
    }

    private function start(Request $request, string $provider, string $purpose)
    {
        abort_unless(self::available($provider), 404);
        $spa = $request->is('spa-auth/*');
        if ($spa) \App\Services\Auth\SpaFrontend::url('/login');
        $request->session()->forget(['state', 'code_verifier', 'social.intent', 'social.signup', SessionSecurity::PENDING]);
        $request->session()->put('social.intent', [
            'provider' => $provider,
            'spa' => $spa,
            'purpose' => $purpose,
            'user_id' => $purpose === 'link' ? (int) $request->user()->id : null,
            'version' => $purpose === 'link' ? (int) $request->user()->auth_version : null,
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);

        // Socialite's stateful redirect stores a random state in the session.
        $redirect = Socialite::driver(self::driver($provider))->redirect();
        return $spa ? response()->json(['data' => ['url' => $redirect->getTargetUrl()]]) : $redirect;
    }

    public function callback(Request $request, string $provider, SessionSecurity $security)
    {
        abort_unless(self::available($provider), 404);
        $intent = $request->session()->pull('social.intent');
        $state = $request->session()->get('state');
        $returnedState = $request->query('state');
        $spa = is_array($intent) && ($intent['spa'] ?? false) === true;
        $link = is_array($intent) && ($intent['purpose'] ?? null) === 'link';
        $valid = is_array($intent) && ($intent['provider'] ?? null) === $provider
            && ($intent['expires_at'] ?? 0) > now()->timestamp
            && in_array($intent['purpose'] ?? null, ['link', 'login', 'signup'], true)
            && is_string($state) && $state !== '' && is_string($returnedState)
            && hash_equals($state, $returnedState)
            && !$request->query('error') && is_string($request->query('code'))
            && $request->query('code') !== '';

        if (!$valid || ($link && !$this->canLink($request, $intent, $security))
            || (!$link && SessionSecurity::guard()->check())) {
            $request->session()->forget(['state', 'code_verifier']);

            return $this->failed($link, $spa);
        }

        try {
            // Never call stateless(). Providers obtain the authenticated
            // subject from their own API; callback email is never an identity.
            $identity = Socialite::driver(self::driver($provider))->user();
            $id = $identity->getId();
        } catch (Throwable) {
            // Do not log provider exceptions containing codes/tokens.
            $request->session()->forget(['state', 'code_verifier']);

            return $this->failed($link, $spa);
        }
        $request->session()->forget(['state', 'code_verifier']);
        if ((!is_string($id) && !is_int($id)) || (string) $id === '' || strlen((string) $id) > 512) {
            return $this->failed($link, $spa);
        }
        // Hash the case-sensitive opaque provider subject (not the email).
        $subject = hash('sha256', (string) $id);

        if ($link) {
            try {
                $user = DB::transaction(function () use ($request, $intent, $provider, $subject, $security) {
                    $user = User::query()->lockForUpdate()->find($intent['user_id']);
                    if (!$user || !$user->hasVerifiedEmail() || (int) $user->auth_version !== $intent['version']
                        || !$security->matches($request, $user) || !$this->recentPassword($request)) {
                        return null;
                    }
                    $existing = $user->socialAccounts()->where('provider', $provider)->first();
                    if ($existing) {
                        // Re-linking the same identity is harmless; replacing one
                        // requires an explicit unlink first.
                        return hash_equals($existing->provider_user_id, $subject) ? $user : null;
                    }
                    $account = new SocialAccount;
                    $account->forceFill(['user_id' => $user->id, 'provider' => $provider, 'provider_user_id' => $subject])->saveOrFail();
                    $security->revoke($user, $request->session()->getId());

                    return $user;
                });
            } catch (UniqueConstraintViolationException) {
                return $this->failed(true);
            }
            if (!$user) {
                return $this->failed(true);
            }
            $security->keepCurrent($request, $user);

            return redirect()->route('security.integrations')->with('success', __('Social account linked.'));
        }

        $account = SocialAccount::query()->where('provider', $provider)->where('provider_user_id', $subject)->first();
        if ($intent['purpose'] === 'signup') {
            // An existing provider identity belongs to the original account.
            // Never create another account or match a provider email.
            if ($account) {
                return $this->failed(false, $spa);
            }
            $request->session()->regenerate(true);
            $request->session()->put('social.signup', [
                'provider' => $provider,
                'subject' => $subject,
                'spa' => $spa,
                'expires_at' => now()->addMinutes(15)->timestamp,
            ]);

            return $spa ? redirect()->away(\App\Services\Auth\SpaFrontend::url('/social-signup')) : redirect()->route('social.signup.email');
        }
        // Unknown sign-in identities must explicitly sign up or link.
        if (!$account) {
            return $this->failed(false, $spa);
        }
        $user = DB::transaction(function () use ($account, $provider, $subject) {
            $user = User::query()->lockForUpdate()->find($account->user_id);

            return $user?->hasVerifiedEmail() && $user->socialAccounts()->where('provider', $provider)
                ->where('provider_user_id', $subject)->lockForUpdate()->first()
                ? $user : null;
        });

        if (!$user) {
            return $this->failed(false, $spa);
        }
        if ($user->twoFactorEnabled()) {
            $security->beginChallenge($request, $user);

            return $spa ? redirect()->away(\App\Services\Auth\SpaFrontend::url('/login?mfa=1')) : redirect()->route('two-factor.challenge');
        }
        $security->login($request, $user);

        return $spa ? redirect()->away(\App\Services\Auth\SpaFrontend::url('/jobs')) : redirect()->intended('/');
    }

    public function unlink(Request $request, string $provider, SessionSecurity $security)
    {
        $user = DB::transaction(function () use ($request, $provider, $security) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($security->matches($request, $user), 403);
            abort_unless($user->socialAccounts()->where('provider', $provider)->delete(), 404);
            $security->revoke($user, $request->session()->getId());

            return $user;
        });
        $security->keepCurrent($request, $user);

        return redirect()->route('security.integrations')->with('success', __('Social account unlinked.'));
    }

    private function recentPassword(Request $request): bool
    {
        return (time() - (int) $request->session()->get('auth.password_confirmed_at', 0))
            <= (int) config('auth.password_timeout');
    }

    private function canLink(Request $request, array $intent, SessionSecurity $security): bool
    {
        $user = SessionSecurity::guard()->user();

        return $user && $user->hasVerifiedEmail() && (int) $user->id === $intent['user_id']
            && (int) $user->auth_version === $intent['version']
            && $security->matches($request, $user) && $this->recentPassword($request);
    }

    private function failed(bool $link, bool $spa = false)
    {
        if ($spa && !$link) return redirect()->away(\App\Services\Auth\SpaFrontend::url('/login?social=failed'));
        return redirect()->route($link ? 'security.integrations' : 'auth.create')
            ->withErrors(['social' => __('Social sign-in failed. Sign in normally to link your account.')]);
    }
}
