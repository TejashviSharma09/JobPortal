<?php

use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Middleware\EnsureSanctumAccount;
use App\Http\Middleware\EnsurePartnerOAuthEnabled;
use App\Http\Middleware\VerifyPartnerToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware('throttle:public-api')->group(function () {
    Route::get('seo/page', [\App\Http\Controllers\Seo\PublicSeoController::class, 'metadata'])->name('seo.page');
    Route::get('search/jobs', \App\Http\Controllers\Api\V1\JobSearchController::class)->name('search.jobs');
    Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('jobs/{job}', [JobController::class, 'show'])->whereNumber('job')->name('jobs.show');
});

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', 'throttle:private-api'])->group(function () {
    Route::get('me', [AccountController::class, 'show'])->middleware(EnsureSanctumAccount::class.':profile:read')->name('me');
    Route::get('me/saved-jobs', [AccountController::class, 'savedJobs'])->middleware(EnsureSanctumAccount::class.':saved-jobs:read')->name('me.saved-jobs');
    Route::post('me/saved-jobs', [AccountController::class, 'saveJob'])
        ->middleware([EnsureSanctumAccount::class.':saved-jobs:read', 'throttle:api-write'])->name('me.saved-jobs.store');
    Route::post('session/check', [AccountController::class, 'checkSession'])->middleware(EnsureSanctumAccount::class.':profile:read')->name('session.check');
});
Route::prefix('v1/partner')->name('api.v1.partner.')->middleware([EnsurePartnerOAuthEnabled::class, 'throttle:partner-token'])->group(function () {
    Route::get('companies/{company}/jobs', [PartnerController::class, 'jobs'])->whereNumber('company')
        ->middleware(VerifyPartnerToken::class.':user,partner:jobs:read')->name('jobs');
    Route::get('status', [PartnerController::class, 'status'])
        ->middleware(VerifyPartnerToken::class.':machine,partner:status')->name('status');
});

Route::post('v1/webhooks/partner', \App\Http\Controllers\Api\V1\PartnerWebhookController::class)
    ->withoutMiddleware(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class)
    ->middleware('throttle:60,1')->name('api.v1.webhooks.partner');

Route::post('v1/webhooks/payments/{gateway}', \App\Http\Controllers\Api\V1\PaymentWebhookController::class)
    ->whereIn('gateway', ['stripe','paypal','razorpay','upi_qr'])
    ->withoutMiddleware(\Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class)
    ->middleware('throttle:120,1')->name('api.v1.webhooks.payments');

// First-party React/Next clients only. PAT and partner credentials cannot
// enter this session-scoped workflow surface.
Route::prefix('v1/spa')->name('api.v1.spa.')->middleware('throttle:public-api')->group(function () {
    Route::get('companies/{company}', [\App\Http\Controllers\Api\V1\SpaController::class, 'company'])->whereNumber('company');
});
Route::prefix('v1/spa')->name('api.v1.spa.')->middleware([
    'auth:sanctum', 'throttle:private-api', EnsureSanctumAccount::class.':profile:read', \App\Http\Middleware\EnsureSpaSession::class,
])->group(function () {
    $spa = \App\Http\Controllers\Api\V1\SpaController::class;
    Route::get('session', [$spa, 'session']);
    Route::get('profile', [$spa, 'profile']);
    Route::get('resumes', [$spa, 'resumes']);
    Route::get('applications', [$spa, 'applications']);
    Route::get('interviews', [$spa, 'interviews']);
    Route::get('notifications', [$spa, 'notifications']);
    Route::get('recruiting-companies', [$spa, 'companies']);
    Route::get('companies/{company}/jobs', [$spa, 'recruiterJobs'])->whereNumber('company');
    Route::get('companies/{company}/applications', [$spa, 'recruiterApplications'])->whereNumber('company');
    Route::get('companies/{company}/counts', [$spa, 'counts'])->whereNumber('company');
    Route::get('companies/{company}/payments', [$spa, 'paymentHistory'])->whereNumber('company')->middleware('password.confirm');
    Route::get('admin', [$spa, 'admin']);
    Route::middleware('throttle:api-write')->group(function () use ($spa) {
        Route::patch('profile', [\App\Http\Controllers\CandidateProfileController::class, 'update'])->middleware('throttle:20,1');
        Route::post('resumes', [\App\Http\Controllers\ResumeController::class, 'store'])->middleware('throttle:10,1');
        Route::post('jobs/{job}/applications', [\App\Http\Controllers\JobApplicationController::class, 'store'])->whereNumber('job');
        Route::patch('applications/{myJobApplication}/withdraw', [\App\Http\Controllers\MyJobApplicationController::class, 'withdraw'])->whereNumber('myJobApplication');
        Route::patch('applications/{jobApplication}/status', [\App\Http\Controllers\ApplicationStatusController::class, 'update'])->whereNumber('jobApplication');
        Route::patch('jobs/{job}/submit', [\App\Http\Controllers\JobLifecycleController::class, 'submit'])->whereNumber('job')->middleware('throttle:30,1');
        Route::patch('jobs/{job}/close', [\App\Http\Controllers\JobLifecycleController::class, 'close'])->whereNumber('job');
        Route::delete('saved-jobs/{job}', [$spa, 'unsave'])->whereNumber('job');
        Route::patch('notifications/{notification}/read', [$spa, 'readNotification'])->whereUuid('notification');
    });
});

Route::prefix('v1/spa')->middleware([
    'auth:sanctum', 'throttle:private-api', EnsureSanctumAccount::class.':profile:read', \App\Http\Middleware\EnsureSpaSession::class,
])->group(function () {
    $work = \App\Http\Controllers\Api\V1\SpaWorkflowController::class;
    Route::get('catalog', [$work, 'catalog']);
    Route::get('jobs/{job}/manage', [$work, 'manageJob'])->whereNumber('job')->withTrashed();
    Route::get('candidate/history', [$work, 'candidateHistory']);
    Route::get('applications/{jobApplication}/history', [$work, 'applicationHistory']);
    Route::get('saved-searches', [$work, 'savedSearches']);
    Route::get('recommendations', [$work, 'recommendations']);
    Route::get('applications/{jobApplication}/review', [$work, 'review']);
    Route::get('applications/{jobApplication}/interviews', [$work, 'interviews']);
    Route::get('companies/{company}/manage', [$work, 'company']);
    Route::get('companies/{company}/members', [$work, 'members']);
    Route::get('companies/{company}/invitations', [$work, 'invitations']);
    Route::get('invitations', [$work, 'inbox']);
    Route::get('resumes/{resume}', [\App\Http\Controllers\ResumeController::class, 'show']);
    Route::get('applications/{jobApplication}/cv', \App\Http\Controllers\CvDownloadController::class);
    Route::middleware('throttle:api-write')->group(function () {
        Route::post('jobs', [\App\Http\Controllers\EmployerJobPostController::class, 'store']);
        Route::patch('jobs/{employer_job_post}', [\App\Http\Controllers\EmployerJobPostController::class, 'update']);
        Route::delete('jobs/{employer_job_post}', [\App\Http\Controllers\EmployerJobPostController::class, 'destroy']);
        Route::patch('jobs/{job}/restore', [\App\Http\Controllers\EmployerJobPostController::class, 'restore'])->withTrashed();
        Route::patch('jobs/{job}/publish', [\App\Http\Controllers\JobLifecycleController::class, 'publish'])->middleware('throttle:30,1');
        Route::patch('jobs/{job}/reject', [\App\Http\Controllers\JobLifecycleController::class, 'reject'])->middleware('throttle:30,1');
        Route::patch('jobs/{job}/cancel-review', [\App\Http\Controllers\JobLifecycleController::class, 'cancel'])->middleware('throttle:30,1');
        Route::post('jobs/{job}/duplicate', [\App\Http\Controllers\JobLifecycleController::class, 'duplicate'])->withTrashed()->middleware('throttle:15,1');
        Route::patch('jobs/{job}/bulk-status', [\App\Http\Controllers\ApplicationStatusController::class, 'bulk'])->middleware('throttle:10,1');
        Route::post('candidate-history/{kind}', [\App\Http\Controllers\CandidateHistoryController::class, 'store'])->whereIn('kind', ['education', 'work']);
        Route::patch('candidate-history/{kind}/{entry}', [\App\Http\Controllers\CandidateHistoryController::class, 'update'])->whereIn('kind', ['education', 'work'])->whereNumber('entry');
        Route::delete('candidate-history/{kind}/{entry}', [\App\Http\Controllers\CandidateHistoryController::class, 'destroy'])->whereIn('kind', ['education', 'work'])->whereNumber('entry');
        Route::post('saved-searches', [\App\Http\Controllers\SavedSearchController::class, 'store'])->middleware('throttle:20,1');
        Route::patch('saved-searches/{search}', [\App\Http\Controllers\SavedSearchController::class, 'update'])->whereNumber('search');
        Route::delete('saved-searches/{search}', [\App\Http\Controllers\SavedSearchController::class, 'destroy'])->whereNumber('search');
        Route::patch('recommendations', [\App\Http\Controllers\JobRecommendationController::class, 'update'])->middleware('throttle:10,1');
        Route::post('applications/{jobApplication}/notes', [\App\Http\Controllers\ApplicationReviewController::class, 'note']);
        Route::put('applications/{jobApplication}/evaluation', [\App\Http\Controllers\ApplicationReviewController::class, 'evaluate']);
        Route::post('applications/{jobApplication}/interviews', [\App\Http\Controllers\InterviewController::class, 'store']);
        Route::patch('applications/{jobApplication}/interviews/{interview}', [\App\Http\Controllers\InterviewController::class, 'update'])->whereNumber('interview');
        Route::patch('applications/{jobApplication}/interviews/{interview}/cancel', [\App\Http\Controllers\InterviewController::class, 'cancel'])->whereNumber('interview');
        Route::patch('applications/{jobApplication}/interviews/{interview}/complete', [\App\Http\Controllers\InterviewController::class, 'complete'])->whereNumber('interview')->name('api.v1.spa.interviews.complete');
        Route::patch('companies/{company}/manage', [\App\Http\Controllers\CompanyProfileController::class, 'update']);
        Route::post('companies/{company}/members', [\App\Http\Controllers\CompanyMembershipController::class, 'store']);
        Route::patch('companies/{company}/members/{member}', [\App\Http\Controllers\CompanyMembershipController::class, 'update'])->whereNumber('member');
        Route::post('companies/{company}/invitations', [\App\Http\Controllers\CompanyInvitationController::class, 'store'])->middleware('throttle:10,1');
        Route::delete('companies/{company}/invitations/{invitation}', [\App\Http\Controllers\CompanyInvitationController::class, 'destroy'])->whereNumber('invitation');
        Route::post('invitations/{invitation}/accept', [\App\Http\Controllers\CompanyInvitationController::class, 'accept'])->whereNumber('invitation');
    });
    Route::prefix('admin')->middleware('can:access-platform-admin')->group(function () use ($work) {
        Route::get('companies', [$work, 'adminCompanies']);
        Route::get('jobs', [$work, 'adminJobs']);
        Route::get('reports', [$work, 'adminReports']);
        Route::get('audit', [$work, 'audit']);
        Route::patch('companies/{company}/verification', [\App\Http\Controllers\PlatformModerationController::class, 'verify'])->middleware('throttle:30,1');
        Route::patch('jobs/{job}/hold', [\App\Http\Controllers\PlatformModerationController::class, 'hold'])->withTrashed()->middleware('throttle:30,1');
        Route::patch('reports/{report}', [\App\Http\Controllers\PlatformModerationController::class, 'resolve'])->middleware('throttle:30,1');
    });
    Route::middleware(['password.confirm', 'throttle:20,1'])->group(function () {
        $payment = \App\Http\Controllers\PaymentController::class;
        Route::get('jobs/{job}/promotion', [$payment, 'create']);
        Route::post('jobs/{job}/promotion', [$payment, 'store']);
        Route::get('payments/{order}', [$payment, 'show'])->whereUuid('order');
        Route::post('payments/{order}/reconcile', [$payment, 'reconcile'])->whereUuid('order');
    });
});

// AIEngine drafts are session-only, with company policy checks on submit and poll.
Route::prefix('v1/spa')->middleware([
    'auth:sanctum', 'throttle:private-api', EnsureSanctumAccount::class.':profile:read',
    \App\Http\Middleware\EnsureSpaSession::class,
])->group(function () {
    Route::post('companies/{company}/ai/requests', [\App\Http\Controllers\Api\V1\AIEngineController::class,'store'])
        ->middleware('throttle:5,1')->whereNumber('company');
    Route::get('companies/{company}/ai/requests/{id}', [\App\Http\Controllers\Api\V1\AIEngineController::class,'show'])
        ->whereNumber('company')->whereUuid('id');
});

Route::prefix('v1/spa')->middleware([
    'auth:sanctum','throttle:private-api', EnsureSanctumAccount::class.':profile:read',
    \App\Http\Middleware\EnsureSpaSession::class,'throttle:10,1',
])->group(function () {
    Route::post('ai/jobs/search',[\App\Http\Controllers\Api\V1\AIVectorController::class,'search']);
    Route::post('companies/{company}/ai/applications/{application}/evidence',[\App\Http\Controllers\Api\V1\AIVectorController::class,'evidence'])->whereNumber('company')->whereNumber('application');
    Route::post('companies/{company}/ai/knowledge',[\App\Http\Controllers\Api\V1\AIVectorController::class,'answer'])->whereNumber('company');
});

Route::prefix('v1/spa')->middleware(['auth:sanctum','throttle:private-api', EnsureSanctumAccount::class.':profile:read', \App\Http\Middleware\EnsureSpaSession::class,'throttle:3,1'])->group(function () {
    Route::post('companies/{company}/ai/documents/extract',[\App\Http\Controllers\Api\V1\AIDocumentController::class,'extract'])->whereNumber('company');
});
