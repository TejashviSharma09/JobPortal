<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\SessionSecurity;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountSecurityController extends Controller
{
    public function __construct(private TwoFactor $twoFactor, private SessionSecurity $sessions) {}

    public function index(Request $request)
    {
        $user = $request->user()->fresh();
        $setup = $this->hasPendingSetup($request, $user);

        return response()->view('security.index', [
            'enabled' => $user->twoFactorEnabled(),
            'setupKey' => $setup ? $user->two_factor_secret : null,
            'remaining' => $user->twoFactorEnabled() ? count($user->two_factor_recovery_codes ?? []) : 0,
        ])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function setup(Request $request)
    {
        $fingerprint = DB::transaction(function () use ($request) {
            $user = $this->lockedUser($request);
            abort_if($user->twoFactorEnabled(), 409);

            $user->forceFill([
                'two_factor_secret' => $this->twoFactor->secret(),
                'two_factor_setup_expires_at' => now()->addMinutes(10),
                'two_factor_last_step' => null,
                'two_factor_recovery_codes' => null,
            ])->saveOrFail();

            return hash('sha256', $user->two_factor_secret);
        });

        $request->session()->put(SessionSecurity::SETUP, $fingerprint);

        return redirect()->route('security.index');
    }

    public function confirm(Request $request)
    {
        $code = $this->code($request);
        [$user, $codes] = DB::transaction(function () use ($request, $code) {
            $user = $this->lockedUser($request);
            abort_if($user->twoFactorEnabled(), 409);

            if (!$this->hasPendingSetup($request, $user) || !$this->twoFactor->consumeTotp($user, $code)) {
                $this->invalidCode();
            }

            $user->two_factor_confirmed_at = now();
            $user->two_factor_setup_expires_at = null;
            $codes = $this->twoFactor->replaceRecoveryCodes($user);
            $this->sessions->revoke($user, $request->session()->getId());

            return [$user, $codes];
        });

        $this->sessions->keepCurrent($request, $user);

        return $this->recoveryView($codes);
    }

    public function regenerate(Request $request)
    {
        $code = $this->code($request);
        [$user, $codes] = DB::transaction(function () use ($request, $code) {
            $user = $this->lockedUser($request);
            $this->requireFactor($user, $code);
            $codes = $this->twoFactor->replaceRecoveryCodes($user);
            $this->sessions->revoke($user, $request->session()->getId());

            return [$user, $codes];
        });

        $this->sessions->keepCurrent($request, $user);

        return $this->recoveryView($codes);
    }

    public function disable(Request $request)
    {
        $code = $this->code($request);
        $user = DB::transaction(function () use ($request, $code) {
            $user = $this->lockedUser($request);
            $this->requireFactor($user, $code);
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_setup_expires_at' => null,
                'two_factor_last_step' => null,
            ]);
            $this->sessions->revoke($user, $request->session()->getId());

            return $user;
        });

        $this->sessions->keepCurrent($request, $user);

        return redirect()->route('security.index')->with('success', __('Two-factor authentication disabled.'));
    }

    public function revokeOtherSessions(Request $request)
    {
        $code = $request->validate(['code' => ['nullable', 'string', 'max:40']])['code'] ?? '';
        $user = DB::transaction(function () use ($request, $code) {
            $user = $this->lockedUser($request);
            if ($user->twoFactorEnabled()) {
                $this->requireFactor($user, $code);
            }

            $this->sessions->revoke($user, $request->session()->getId());

            return $user;
        });

        $this->sessions->keepCurrent($request, $user);

        return redirect()->route('security.index')->with('success', __('Other sessions revoked.'));
    }

    private function hasPendingSetup(Request $request, User $user): bool
    {
        $fingerprint = $request->session()->get(SessionSecurity::SETUP);

        return !$user->twoFactorEnabled()
            && $user->two_factor_setup_expires_at?->isFuture()
            && $user->two_factor_secret
            && is_string($fingerprint)
            && hash_equals(hash('sha256', $user->two_factor_secret), $fingerprint);
    }

    private function lockedUser(Request $request): User
    {
        $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($this->sessions->matches($request, $user), 403);

        return $user;
    }

    private function code(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
    }

    private function requireFactor(User $user, #[\SensitiveParameter] string $code): void
    {
        if (!$this->twoFactor->consume($user, $code)) {
            $this->invalidCode();
        }
    }

    private function invalidCode(): never
    {
        throw ValidationException::withMessages(['code' => __('Invalid or already used security code.')]);
    }

    private function recoveryView(array $codes)
    {
        return response()->view('security.recovery-codes', compact('codes'))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
