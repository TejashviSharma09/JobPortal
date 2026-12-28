<?php

use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Middleware\EnsureSanctumAccount;
use App\Http\Middleware\EnsurePartnerOAuthEnabled;
use App\Http\Middleware\VerifyPartnerToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->middleware('throttle:public-api')->group(function () {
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
