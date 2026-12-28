<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->intended(route('jobs.index'))
            : view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        // The form request verifies actor ID and email hash. Recheck the current
        // email under the same row lock used by profile updates.
        $verified = DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless(hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash')), 403);

            if ($user->hasVerifiedEmail()) {
                return null;
            }

            return $user->markEmailAsVerified() ? $user : null;
        });

        if ($verified !== null) {
            $request->user()->refresh();
            event(new Verified($verified));
        }

        if ($request->session()->pull('spa.verify_email')) return redirect()->away(\App\Services\Auth\SpaFrontend::url('/jobs'));
        return redirect()->intended(route('jobs.index'))->with('success', __('Email verified.'));
    }

    public function send(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        if ($request->is('spa-auth/*')) {
            \App\Services\Auth\SpaFrontend::url('/verify-email');
            $request->session()->put('spa.verify_email', true);
        }
        if ($request->user()->hasVerifiedEmail()) {
            if ($request->is('spa-auth/*')) return response()->json(['data' => ['sent' => false]]);
            return redirect()->route('jobs.index');
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            if ($request->is('spa-auth/*')) abort(503);
            return back()->with('error', __('The verification email could not be sent. Please try again later.'));
        }

        if ($request->is('spa-auth/*')) return response()->json(['data' => ['sent' => true]]);
        return back()->with('success', __('A new verification link has been sent.'));
    }
}