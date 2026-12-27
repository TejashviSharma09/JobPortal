<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PrivatePdfDownload
{
    // Call only after resource authorization and namespace/path validation.
    public function response(string $path, string $filename): StreamedResponse
    {
        try {
            $disk = Storage::disk('private');
            abort_unless($disk->exists($path), 404);
            // Open before sending headers so an unreadable file fails cleanly.
            $stream = $disk->readStream($path);
        } catch (FilesystemException) {
            abort(503, 'Document temporarily unavailable.');
        }

        abort_unless(is_resource($stream), 503, 'Document temporarily unavailable.');

        return response()->streamDownload(static function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
