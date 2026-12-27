<?php

namespace App\Services;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ResumeStorageService
{
    public function upload(UploadedFile $file, int $userId): string
    {
        $directory = "resumes/users/{$userId}";
        $name = Str::uuid().'.pdf';
        $path = "{$directory}/{$name}";

        try {
            if (Storage::disk('private')->putFileAs($directory, $file, $name, 'private') !== $path) {
                throw new RuntimeException('Unable to store resume.');
            }

            return $path;
        } catch (Throwable $exception) {
            $this->cleanup($path);
            throw $exception;
        }
    }

    public function available(Resume $resume, User $owner): bool
    {
        return $this->validOwnerPath($resume, $owner) && Storage::disk('private')->exists($resume->path);
    }

    public function validOwnerPath(Resume $resume, User $owner): bool
    {
        $prefix = "resumes/users/{$owner->id}/";

        return $resume->disk === 'private'
            && $resume->mime_type === 'application/pdf'
            && str_starts_with($resume->path, $prefix)
            && Str::isUuid(pathinfo(substr($resume->path, strlen($prefix)), PATHINFO_FILENAME))
            && $resume->path === $prefix.pathinfo($resume->path, PATHINFO_FILENAME).'.pdf';
    }

    public function cleanup(string $path): void
    {
        try {
            if (!Storage::disk('private')->delete($path)) {
                throw new RuntimeException('Unable to remove incomplete resume upload.');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}