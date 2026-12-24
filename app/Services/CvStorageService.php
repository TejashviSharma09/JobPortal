<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class CvStorageService
{
    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function upload(UploadedFile $file, int $jobId) : string {
        $fileName = Str::uuid().".pdf";
        $directory = "cvs/jobs/{$jobId}"; 
        $path = "{$directory}/{$fileName}"; 
        
        try {
            $stored = Storage::disk("private")->putFileAs($directory, $file, $fileName); 

            if( false === $stored ) {
                throw new RuntimeException("Unable to store CV."); 
            }
            return $stored; 
        } catch(Throwable $exception) {
            $this->cleanUp($path); 

            throw $exception;
        }

    }

    public function snapshot(string $source, int $jobId): string
    {
        $path = "cvs/jobs/{$jobId}/".Str::uuid().'.pdf';

        try {
            if (!Storage::disk('private')->copy($source, $path)) {
                throw new RuntimeException('Unable to copy saved resume.');
            }

            return $path;
        } catch (Throwable $exception) {
            $this->cleanUp($path);
            throw $exception;
        }
    }

    public function delete(?string $path) : void {
        if(!$path) return; 

        if(!Storage::disk("private")->delete($path)) {
            throw new RuntimeException("Unable to delete CV.");
        }
    }

    public function cleanUp(?string $path) : void {
        try{
            $this->delete($path);
        } catch(Throwable $exception) {
            report($exception);
        }
    }


}
