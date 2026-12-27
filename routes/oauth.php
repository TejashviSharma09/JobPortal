<?php

use App\Http\Middleware\EnsurePartnerOAuthEnabled;
use App\Http\Middleware\PartnerConsent;
use App\Http\Middleware\PartnerTokenExchange;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

Route::prefix('oauth')->name('passport.')->middleware(EnsurePartnerOAuthEnabled::class)->group(function () {
    Route::post('token', [AccessTokenController::class, 'issueToken'])
        ->middleware(['throttle:partner-token', PartnerTokenExchange::class])->name('token');
    Route::middleware(['web', 'auth', 'auth.session', 'verified', 'password.confirm', 'throttle:partner-token', PartnerConsent::class])->group(function () {
        Route::get('authorize', [AuthorizationController::class, 'authorize'])->name('authorizations.authorize');
        Route::post('authorize', [ApproveAuthorizationController::class, 'approve'])->name('authorizations.approve');
        Route::delete('authorize', [DenyAuthorizationController::class, 'deny'])->name('authorizations.deny');
    });
});
