<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Auth\SessionSecurity;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request)
    {
        if (!$this->pending($request)) {
            return redirect()->route('auth.create');
        }

        return response()->view('auth.two-factor-challenge')->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, TwoFactor $twoFactor, SessionSecurity $security)
    {
        $pending = $this->pending($request);
        if (!$pending) {
            if ($request->is('spa-auth/*')) abort(422, 'Challenge expired');
            return redirect()->route('auth.create');
        }

        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $user = DB::transaction(function () use ($pending, $code, $twoFactor) {
            $user = User::query()->lockForUpdate()->find($pending['user_id']);

            if (!$user || !$user->twoFactorEnabled() || (int) $user->auth_version !== $pending['version']
                || $pending['expires_at'] <= now()->timestamp) {
                return null;
            }

            if (!$twoFactor->consume($user, $code)) {
                throw ValidationException::withMessages(['code' => __('Invalid or already used security code.')]);
            }

            $user->saveOrFail();

            return $user;
        });

        if (!$user) {
            $request->session()->forget(SessionSecurity::PENDING);
            if ($request->is('spa-auth/*')) abort(422, 'Challenge expired');

            return redirect()->route('auth.create');
        }

        $security->login($request, $user, mfaVerified: true);

        return $request->is('spa-auth/*') ? response()->json(['data' => ['authenticated' => true]]) : redirect()->intended('/');
    }

    private function pending(Request $request): ?array
    {
        $pending = $request->session()->get(SessionSecurity::PENDING);

        if (!is_array($pending) || !isset($pending['user_id'], $pending['version'], $pending['expires_at'])
            || $pending['expires_at'] <= now()->timestamp) {
            $request->session()->forget(SessionSecurity::PENDING);

            return null;
        }

        return $pending;
    }
}
