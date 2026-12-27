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
