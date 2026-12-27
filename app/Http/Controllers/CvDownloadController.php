<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Services\CvStorageService;
use App\Services\PrivatePdfDownload;


class CvDownloadController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(JobApplication $jobApplication, CvStorageService $storage, PrivatePdfDownload $download)
    {
        $this->authorize("downloadCv", $jobApplication); 

        abort_unless($storage->validApplicationPath($jobApplication), 404);

        return $download->response($jobApplication->cv_path, "CV-{$jobApplication->id}.pdf");
    }
}
