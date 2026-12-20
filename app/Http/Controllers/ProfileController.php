<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Models\User;
use App\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;
use Illuminate\Support\Facades\Hash;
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

        try {
            if ($request->hasFile('avatar')) {
                $newPath = $this->avatarService->upload(
                    $request->file('avatar'),
                    $request->user()->id
                );
            }

            DB::transaction(function () use (
                $request, $newPath, &$oldPath
            ) {
                $user = User::query()
                    ->lockForUpdate()
                    ->findOrFail($request->user()->id);

                $user->fill($request->safe()->only([
                    'name', 'email', 'phone', 'bio',
                ]));

                if ($user->isDirty('email')) {
                    $password = $request->validated('current_password');
                    if (!is_string($password) || !Hash::check($password, $user->password)) {
                        throw ValidationException::withMessages([
                            'current_password' =>
                                'Enter your current password to change your email.',
                        ]);
                    }

                    $user->email_verified_at = null;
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

        return back()->with(
            'success',
            'Profile updated successfully.'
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