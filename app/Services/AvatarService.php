<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use RuntimeException;
use Throwable;

class AvatarService
{
    private const SIZES = [
        'small'  => 80,
        'medium' => 256,
        'large'  => 512,
    ];

    public function upload(
        UploadedFile $file,
        int $userId
    ): string {
        $manager = new ImageManager(new Driver());

        $directory = "avatars/{$userId}/" . Str::uuid();

        $disk = Storage::disk('public');

        try {
            foreach (self::SIZES as $name => $size) {

                $image = $manager
                    ->read($file->getRealPath())
                    ->cover($size, $size)
                    ->toWebp(quality: 85, strip: true);

                $stored = $disk->put(
                    "{$directory}/{$name}.webp",
                    (string) $image
                );

                if (!$stored) {
                    throw new RuntimeException(
                        'Unable to store avatar.'
                    );
                }
            }

            return $directory;

        } catch (Throwable $exception) {
            // $this->delete($directory);
            try {
                $this->delete($directory);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }
    }

    public function delete(?string $directory): void
    {
        if (!$directory) {
            return;
        }

        // Storage::disk('public')
        //     ->deleteDirectory($directory);
        if (!Storage::disk('public')->deleteDirectory($directory)) {
            throw new RuntimeException(
                'Unable to delete avatar directory.'
            );
        }
    }
}