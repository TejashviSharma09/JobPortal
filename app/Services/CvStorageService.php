<?php

namespace App\Services;

use App\Models\JobApplication;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CvStorageService
{
    // Reserve the exact generated destination BEFORE any file I/O. A crash
    // leaves a durable intent, even when the upload method never returns.
    private function reserve(int $jobId): string {
        $path = "cvs/jobs/{$jobId}/".Str::uuid().'.pdf';
        DB::table('pending_cv_uploads')->insert(['path' => $path, 'created_at' => now()]);

        return $path;
    }

    public function upload(UploadedFile $file, int $jobId): string
    {
        $path = $this->reserve($jobId);
        
        try {
            if (Storage::disk('private')->putFileAs(dirname($path), $file, basename($path), 'private') !== $path) {
                throw new RuntimeException('Unable to store CV.');
            }
            return $path;
        } catch (Throwable $exception) {
            $this->cleanUp($path);

            throw $exception;
        }

    }

    public function snapshot(string $source, int $jobId): string
    {
        $path = $this->reserve($jobId);

        try {
            if (!Storage::disk('private')->copy($source, $path) || !Storage::disk('private')->setVisibility($path, 'private')) {
                throw new RuntimeException('Unable to copy saved resume.');
            }

            return $path;
        } catch (Throwable $exception) {
            $this->cleanUp($path);
            throw $exception;
        }
    }

    public function validApplicationPath(JobApplication $application): bool
    {
        $path = $application->cv_path;
        if (!is_string($path)) {
            return false;
        }
        // Legacy uploads used store("cvs", "private") with a generated basename.
        // Keep them readable, but never allow other private namespaces or traversal.
        if (preg_match('~^cvs/[A-Za-z0-9_-]{1,128}\.pdf$~D', $path)) {
            return true;
        }

        return (bool) preg_match('~^cvs/jobs/([1-9][0-9]*)/([0-9a-f-]{36})\.pdf$~D', $path, $matches)
            && $matches[1] === (string) $application->job_id && Str::isUuid($matches[2]);
    }

    // Called only inside the transaction that inserts the application/history.
    // Commit transfers ownership to the application and removes the intent.
    public function claim(string $path): void
    {
        if (DB::table('pending_cv_uploads')->where('path', $path)->delete() !== 1) {
            throw new RuntimeException('Pending CV reservation is missing.');
        }
    }

    // Only for abandoned intents. Online callers own the failed upload;
    // bulk reconciliation requires stopped writers (see command/runbook).
    public function reconcile(string $path): void
    {
        if (!preg_match('~^cvs/jobs/[1-9][0-9]*/([0-9a-f-]{36})\.pdf$~D', $path, $matches)
            || !Str::isUuid($matches[1])) {
            throw new RuntimeException('Invalid pending CV path.');
        }
        if (!DB::table('pending_cv_uploads')->useWritePdo()->where('path', $path)->exists()) {
            // No intent means the application may have committed. Never delete.
            return;
        }
        if (DB::table('job_applications')->useWritePdo()->where('cv_path', $path)->exists()
            || DB::table('resumes')->useWritePdo()->where('disk', 'private')->where('path', $path)->exists()) {
            throw new RuntimeException('Pending CV is referenced; manual reconciliation required.');
        }
        $disk = Storage::disk('private');
        if ($disk->exists($path) && !$disk->delete($path)) {
            throw new RuntimeException('Unable to delete pending CV.');
         }
        // If this fails, the durable intent remains; a missing file is safe to retry.
        DB::table('pending_cv_uploads')->where('path', $path)->delete();
    }

    public function cleanUp(string $path): void
    {
        try {
            $this->reconcile($path);
        } catch (Throwable $exception) {
            // If DB outcome is ambiguous or storage fails, keep the intent.
            report($exception);
        }
    }


}
