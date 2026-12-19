<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use Illuminate\Support\Facades\Storage;


class CvDownloadController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(JobApplication $jobApplication)
    {
        $this->authorize("downloadCv", $jobApplication); 

        $disk = Storage::disk("private"); 
        $path = $jobApplication->cv_path; 

        abort_unless(
            $path && $disk->exists($path), 
            404
        ); 

        return $disk->download(
            $path,
            "CV-{$jobApplication->id}.pdf",
            [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }
}
