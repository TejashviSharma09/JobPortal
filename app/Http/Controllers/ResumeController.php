<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreResumeRequest;
use App\Models\Resume;
use App\Models\User;
use App\Services\ResumeStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ResumeController extends Controller
{
    public function store(StoreResumeRequest $request, ResumeStorageService $storage)
    {
        $file = $request->file('resume');
        $name = Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', $file->getClientOriginalName()) ?: 'resume.pdf', 255, '');
        $size = $file->getSize();
        $hash = hash_file('sha256', $file->getRealPath());
        if ($hash === false || $size === false) {
            throw new RuntimeException('Unable to read resume.');
        }

        // External storage is not inside the DB lock.
        $path = $storage->upload($file, $request->user()->id);

        try {
            DB::transaction(function () use ($request, $name, $size, $hash, $path) {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($user->hasVerifiedEmail(), 403);
                $profile = $user->candidateProfile()->firstOrNew([]);
                if (!$profile->exists && !$profile->saveOrFail()) {
                    throw new RuntimeException('Candidate profile could not be saved.');
                }
                // Bounded storage for the MVP; immutable records avoid breaking submitted CVs.
                if ($profile->resumes()->count() >= 20) {
                    throw ValidationException::withMessages(['resume' => __('You can save up to 20 resumes.')]);
                }

                $resume = $profile->resumes()->make();
                if (!$resume->forceFill([
                    'disk' => 'private', 'path' => $path, 'original_name' => $name,
                    'mime_type' => 'application/pdf', 'size_bytes' => $size, 'sha256' => $hash,
                ])->saveOrFail()) {
                    throw new RuntimeException('Resume metadata could not be saved.');
                }
            });
        } catch (Throwable $exception) {
            $storage->cleanup($path);
            throw $exception;
        }

        return redirect()->route('candidate-profile.edit')->with('success', __('Resume saved privately.'));
    }

    public function show(Request $request, Resume $resume, ResumeStorageService $storage)
    {
        $this->authorize('view', $resume);
        abort_unless($storage->available($resume, $request->user()), 404);

        return Storage::disk('private')->download($resume->path, "Resume-{$resume->id}.pdf", [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}