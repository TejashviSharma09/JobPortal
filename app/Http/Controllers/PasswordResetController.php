<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\NewPassword;
use App\Services\Auth\SessionSecurity;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        try {
            Password::sendResetLink($credentials);
        } catch (TransportExceptionInterface $exception) {
            report($exception);
        }

        // Identical response for existing, missing and broker-throttled accounts.
        return back()->with('success', __('If that email is registered, a password reset link will be sent.'));
    }

    public function edit(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return response()->view('auth.reset-password', [
            'token' => $token,
            'email' => is_string($email) ? $email : '',
        ])->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, SessionSecurity $security): RedirectResponse
    {
        $credentials = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'confirmed', PasswordRule::min(12), new NewPassword],
        ]);

        $resetUser = null;
        $status = DB::transaction(function () use ($credentials, &$resetUser, $security) {
            // Serialize password resets and email changes for the same existing user.
            User::query()->where('email', $credentials['email'])->lockForUpdate()->first();

            return Password::reset($credentials, function (User $user, string $password) use (&$resetUser, $security) {
                // Hash raw input explicitly; the hashed cast recognizes the result.
                $user->forceFill(['password' => Hash::make($password)]);
                // Keep MFA enabled; revoke sessions/remember tokens and any
                // password-validated challenge from before the password reset.
                $security->revoke($user);

                $resetUser = $user;
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __('This reset link is invalid or expired.')])
                ->withInput($request->only('email'));
        }

        event(new PasswordReset($resetUser));

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.create')->with('success', __('Password reset. Sign in with your new password.'));
    }
}