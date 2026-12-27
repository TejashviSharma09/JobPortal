<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function __construct(
        private AvatarService $avatarService
    ) {}

    public function edit(Request $request)
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(UpdateProfileRequest $request)
    {
        $newPath = null;
        $oldPath = null;
        $emailChanged = false;

        try {
            if ($request->hasFile('avatar')) {
                $newPath = $this->avatarService->upload(
                    $request->file('avatar'),
                    $request->user()->id
                );
            }

            DB::transaction(function () use (
                $request, $newPath, &$oldPath, &$emailChanged 
            ) {
                $user = User::query()
                    ->lockForUpdate()
                    ->findOrFail($request->user()->id);

                $previousIdentity = clone $user;
                $user->fill($request->safe()->only([
                    'name', 'email', 'phone', 'bio',
                ]));

                if ($request->has('recruitment_digest_enabled')) {
                    $user->recruitment_digest_enabled = $request->boolean('recruitment_digest_enabled');
                }

                if ($user->isDirty('email')) {
                    $password = $request->validated('current_password');
                    if (!is_string($password) || !Hash::check($password, $user->password)) {
                        throw ValidationException::withMessages([
                            'current_password' =>
                                __('Enter your current password to change your email.'),
                        ]);
                    }

                    // Email-keyed reset tokens must not survive reassignment of either address.
                    Password::broker()->deleteToken($previousIdentity);
                    Password::broker()->deleteToken($user);
                    $user->email_verified_at = null;
                    $emailChanged = true;
                }

                if ($newPath) {
                    $oldPath = $user->avatar_path;
                    $user->avatar_path = $newPath;
                }

                $user->save();
            });

        } catch (Throwable $exception) {
            $this->cleanupAvatar($newPath);

            throw $exception;
        }

        $this->cleanupAvatar($oldPath);

        if ($emailChanged) {
            $user = $request->user()->refresh();

            try {
                $user->sendEmailVerificationNotification();
            } catch (TransportExceptionInterface $exception) {
                report($exception);

                return redirect()->route('verification.notice')
                    ->with('error', __('Email changed, but the verification link could not be sent. Please resend it.'));
            }

            return redirect()->route('verification.notice')
                ->with('success', __('Email changed. Verify your new email address.'));
        }

        return back()->with(
            'success',
            __('Profile updated successfully.')
        );
    }

    public function destroyAvatar(Request $request)
    {
        $oldPath = DB::transaction(function () use ($request) {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->id);

            $path = $user->avatar_path;

            $user->avatar_path = null;
            $user->save();

            return $path;
        });

        $this->cleanupAvatar($oldPath);

        return back()->with(
            'success',
            'Avatar removed successfully.'
        );
    }

    private function cleanupAvatar(?string $path): void
    {
        try {
            $this->avatarService->delete($path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}