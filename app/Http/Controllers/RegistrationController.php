<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\Auth\SessionSecurity;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request, SessionSecurity $security): RedirectResponse|JsonResponse
    {
        $spa = $request->is('spa-auth/*') && filled(config('spa.frontend_url'));
        if ($spa) \App\Services\Auth\SpaFrontend::url('/verify-email');
        try {
            // Never accept roles, memberships, verification status or IDs from the request.
            $user = DB::transaction(function () use ($request) {
                $data = $request->safe()->only(['name', 'email', 'password']);
                // Always hash raw input, even if it resembles a valid password hash.
                $data['password'] = Hash::make($data['password']);
                $user = User::create($data);
                $locale = $request->session()->get('locale');
                $timezone = $request->session()->get('display_timezone');
                if (\App\Services\Localization::validLocale($locale) || \App\Services\Localization::validTimezone($timezone)) {
                    $user->forceFill([
                        'locale' => \App\Services\Localization::validLocale($locale) ? $locale : null,
                        'timezone' => \App\Services\Localization::validTimezone($timezone) ? $timezone : null,
                    ])->saveOrFail();
                }
                // Do not inherit an abandoned token associated with a reused email.
                Password::broker()->deleteToken($user);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (User::where('email', $request->validated('email'))->exists()) {
                throw ValidationException::withMessages(['email' => __('This email is already registered.')]);
            }

            throw $exception;
        }

        $security->login($request, $user);
        if ($spa) $request->session()->put('spa.verify_email', true);

        try {
            event(new Registered($user));
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            if ($request->is('spa-auth/*')) return response()->json(['data' => ['verification_required' => true, 'email_sent' => false]], 201);
            return redirect()->route('verification.notice')
                ->with('error', __('Your account was created, but the verification email could not be sent. Please resend it.'));
        }

        return $request->is('spa-auth/*') ? response()->json(['data' => ['verification_required' => true, 'email_sent' => true]], 201) : redirect()->route('verification.notice');
    }
}