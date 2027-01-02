<?php

use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RecruitmentReportController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\PasswordResetController;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Auth\IntegrationController;
use App\Http\Controllers\Auth\CalendarIntegrationController;
use App\Http\Controllers\Auth\PersonalTokenController;
use App\Http\Controllers\Auth\SocialController;
use App\Http\Controllers\Auth\SocialSignupController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\TwoFactorChallengeController;
use App\Http\Controllers\CandidateProfileController;
use App\Http\Controllers\CandidateHistoryController;
use App\Http\Controllers\RecruiterCandidateProfileController;
use App\Http\Controllers\SavedJobController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\JobRecommendationController;
use App\Http\Controllers\RealtimeChannelController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\CompanyMembershipController;
use App\Http\Controllers\CompanyInvitationController;
use App\Http\Controllers\RecruiterDashboardController;
use App\Http\Controllers\RecruitingCompanyController;
use App\Http\Controllers\CvDownloadController;
use App\Http\Controllers\EmployerController;
use App\Http\Controllers\EmployerJobPostController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\ApplicationStatusController;
use App\Http\Controllers\ApplicationReviewController;
use App\Http\Controllers\InterviewController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\JobLifecycleController;
use App\Http\Controllers\MyJobApplicationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Public SEO data and React's first-response HTML; no authenticated records.
Route::get('seo/render/{path}', [\App\Http\Controllers\Seo\PublicSeoController::class, 'render'])
    ->where('path', '.*')->middleware('throttle:public-api');
Route::get('seo/robots.txt', [\App\Http\Controllers\Seo\PublicSeoController::class, 'robots']);
Route::get('seo/sitemap.xml', [\App\Http\Controllers\Seo\PublicSeoController::class, 'sitemap'])->middleware('throttle:public-api');
Route::get('seo/sitemap-{type}-{page}.xml', [\App\Http\Controllers\Seo\PublicSeoController::class, 'urls'])
    ->whereIn('type', ['jobs', 'companies'])->whereNumber('page')->middleware('throttle:public-api');
Route::get('seo/sitemap-{type}.xml', [\App\Http\Controllers\Seo\PublicSeoController::class, 'urls'])
    ->whereIn('type', ['pages'])->middleware('throttle:public-api');

// Route::redirect("", "jobs");
Route::get("", fn() => to_route("jobs.index"));
Route::get('companies/{company}/google-reviews', [\App\Http\Controllers\CompanyGoogleController::class, 'reviews'])
    ->middleware('throttle:google-reviews')->name('companies.google-reviews');
Route::resource("jobs", JobController::class)->only(["index", "show"]);
Route::post('preferences/locale', [\App\Http\Controllers\LocaleController::class, 'update'])
    ->middleware(['auth.session', 'throttle:20,1'])->name('locale.update');

Route::get('social/{provider}/callback', [SocialController::class, 'callback'])
    ->whereIn('provider', SocialController::PROVIDERS)->middleware('throttle:social')->block(30, 10)->name('social.callback');

Route::middleware("guest")->group(function() {
    Route::get("login", fn() => to_route("auth.create"))->name("login"); 
    
    // Route::resource("auth", AuthController::class)->only(["create", "store"]);
    Route::get('auth/create', [AuthController::class, 'create'])
        ->name('auth.create');

    Route::post('auth', [AuthController::class, 'store'])
        ->middleware('throttle:login')
        ->name('auth.store');
    Route::post('social/{provider}/login', [SocialController::class, 'login'])
        ->whereIn('provider', SocialController::PROVIDERS)->middleware('throttle:social')->block(30, 10)->name('social.login');
    Route::post('social/{provider}/signup', [SocialController::class, 'signup'])
        ->whereIn('provider', SocialController::PROVIDERS)->middleware('throttle:social')->block(30, 10)->name('social.signup.start');
    Route::get('social/signup/email', [SocialSignupController::class, 'email'])->name('social.signup.email');
    Route::post('social/signup/email', [SocialSignupController::class, 'send'])
        ->middleware('throttle:social-email')->block(30, 10)->name('social.signup.send');
    Route::get('social/signup/verify/{challenge}', [SocialSignupController::class, 'verify'])
        ->middleware(['signed', 'throttle:social'])->block(30, 10)->name('social.signup.verify');
    Route::get('social/signup/finish', [SocialSignupController::class, 'finish'])->name('social.signup.finish');
    Route::post('social/signup/finish', [SocialSignupController::class, 'store'])
        ->middleware('throttle:registration')->block(30, 10)->name('social.signup.store');

    Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');
    Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:two-factor-challenge')->name('two-factor.verify');
    
    Route::get('register', [RegistrationController::class, 'create'])->name('register');
    Route::post('register', [RegistrationController::class, 'store'])
        ->middleware('throttle:registration')->name('register.store');

    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:password-email')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:password-reset')->name('password.update');
    
});

// Route::middleware("auth")->group(function() {
Route::middleware(["auth", "auth.session"])->group(function() {
    Route::get('confirm-password', [ConfirmPasswordController::class, 'create'])->name('password.confirm');
    Route::post('confirm-password', [ConfirmPasswordController::class, 'store'])
        ->middleware('throttle:password-confirmation')->name('password.confirm.store');

    Route::prefix('security')->name('security.')->middleware('password.confirm')->group(function () {
        Route::get('/', [AccountSecurityController::class, 'index'])->name('index');
        Route::middleware('verified')->group(function () {
            Route::get('integrations', [IntegrationController::class, 'index'])->name('integrations');
            Route::get('api-demo', [IntegrationController::class, 'demo'])->name('api-demo');
            Route::prefix('calendar')->name('calendar.')->group(function () {
                Route::get('/', [CalendarIntegrationController::class, 'index'])->name('index');
                Route::middleware('throttle:account-security')->group(function () {
                    Route::post('connect', [CalendarIntegrationController::class, 'connect'])->block(30, 10)->name('connect');
                    Route::get('callback', [CalendarIntegrationController::class, 'callback'])->block(30, 10)->name('callback');
                    Route::delete('connection', [CalendarIntegrationController::class, 'disconnect'])->block(30, 10)->name('disconnect');
                    Route::post('interviews/{interview}', [CalendarIntegrationController::class, 'sync'])->whereNumber('interview')->name('sync');
                });
            });
            Route::middleware('throttle:account-security')->group(function () {
                Route::post('tokens', [PersonalTokenController::class, 'store'])->name('tokens.store');
                Route::delete('tokens/{token}', [PersonalTokenController::class, 'destroy'])->whereNumber('token')->name('tokens.destroy');
                Route::post('social/{provider}/link', [SocialController::class, 'link'])->whereIn('provider', SocialController::PROVIDERS)->block(30, 10)->name('social.link');
                Route::delete('social/{provider}', [SocialController::class, 'unlink'])->whereIn('provider', SocialController::PROVIDERS)->name('social.unlink');
                Route::delete('partner/{client}', [IntegrationController::class, 'revokePartner'])->whereUuid('client')->name('partner.revoke');
            });
        });
        Route::middleware('throttle:account-security')->group(function () {
            Route::post('two-factor', [AccountSecurityController::class, 'setup'])->name('two-factor.setup');
            Route::post('two-factor/confirm', [AccountSecurityController::class, 'confirm'])->name('two-factor.confirm');
            Route::post('two-factor/recovery-codes', [AccountSecurityController::class, 'regenerate'])->name('two-factor.recovery');
            Route::delete('two-factor', [AccountSecurityController::class, 'disable'])->name('two-factor.disable');
            Route::delete('sessions/others', [AccountSecurityController::class, 'revokeOtherSessions'])->name('sessions.revoke');
        });
    });

    // Route::delete("logout", fn() => to_route("auth.destroy"));  // Security POV: must be 'delete' verb and not 'get' 
    Route::delete("logout", [AuthController::class, "destroy"])->name("logout");
    // Route::delete("auth", "AuthController@destroy");
    Route::delete("auth", [AuthController::class, "destroy"])->name("auth.destroy");

    Route::get('email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:verification-link'])->name('verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:verification-resend')->name('verification.send');

    Route::middleware('verified')->group(function () {
        Route::post('broadcasting/auth', RealtimeChannelController::class)
            ->middleware('throttle:60,1')->name('realtime.auth');
        Route::get('candidate-profile', [CandidateProfileController::class, 'edit'])->name('candidate-profile.edit');
        Route::patch('candidate-profile', [CandidateProfileController::class, 'update'])
            ->middleware('throttle:20,1')->name('candidate-profile.update');
        Route::post('candidate-history/{kind}', [CandidateHistoryController::class, 'store'])
            ->whereIn('kind', ['education', 'work'])->middleware('throttle:30,1')->name('candidate-history.store');
        Route::patch('candidate-history/{kind}/{entry}', [CandidateHistoryController::class, 'update'])
            ->whereIn('kind', ['education', 'work'])->whereNumber('entry')->middleware('throttle:30,1')->name('candidate-history.update');
        Route::delete('candidate-history/{kind}/{entry}', [CandidateHistoryController::class, 'destroy'])
            ->whereIn('kind', ['education', 'work'])->whereNumber('entry')->middleware('throttle:30,1')->name('candidate-history.destroy');
        Route::get('companies/{company}/candidates', [RecruiterCandidateProfileController::class, 'index'])
            ->middleware('throttle:60,1')->name('recruiter-candidates.index');
        Route::get('companies/{company}/candidates/{candidateProfile}', [RecruiterCandidateProfileController::class, 'show'])
            ->middleware('throttle:60,1')->name('recruiter-candidates.show');

        Route::get('recommendations', [JobRecommendationController::class, 'index'])->name('recommendations.index');
        Route::patch('recommendations', [JobRecommendationController::class, 'update'])->middleware('throttle:10,1')->name('recommendations.update');
        Route::get('saved-searches', [SavedSearchController::class, 'index'])->name('saved-searches.index');
        Route::post('saved-searches', [SavedSearchController::class, 'store'])->middleware('throttle:20,1')->name('saved-searches.store');
        Route::patch('saved-searches/{search}', [SavedSearchController::class, 'update'])->whereNumber('search')->middleware('throttle:20,1')->name('saved-searches.update');
        Route::delete('saved-searches/{search}', [SavedSearchController::class, 'destroy'])->whereNumber('search')->middleware('throttle:20,1')->name('saved-searches.destroy');
        Route::get('saved-jobs', [SavedJobController::class, 'index'])->name('saved-jobs.index');
        Route::post('saved-jobs/{job}', [SavedJobController::class, 'store'])
            ->middleware('throttle:30,1')->name('saved-jobs.store');
        Route::delete('saved-jobs/{jobId}', [SavedJobController::class, 'destroy'])
            ->whereNumber('jobId')->middleware('throttle:30,1')->name('saved-jobs.destroy');

        Route::post('resumes', [ResumeController::class, 'store'])
            ->middleware('throttle:10,1')->name('resumes.store');
        Route::get('resumes/{resume}', [ResumeController::class, 'show'])->name('resumes.show');

        Route::middleware(['password.confirm', 'throttle:20,1'])->group(function () {
            Route::get('jobs/{job}/promotion', [\App\Http\Controllers\PaymentController::class, 'create'])->name('payments.create');
            Route::post('jobs/{job}/promotion', [\App\Http\Controllers\PaymentController::class, 'store'])->name('payments.store');
            Route::get('companies/{company}/payments', [\App\Http\Controllers\PaymentController::class, 'history'])->name('payments.history');
            Route::get('payments/{order}', [\App\Http\Controllers\PaymentController::class, 'show'])->whereUuid('order')->name('payments.show');
            Route::post('payments/{order}/reconcile', [\App\Http\Controllers\PaymentController::class, 'reconcile'])->whereUuid('order')->name('payments.reconcile');
        });
        Route::get('companies/{company}/profile', [CompanyProfileController::class, 'edit'])->name('company-profile.edit');
        Route::patch('companies/{company}/profile', [CompanyProfileController::class, 'update'])
            ->middleware('throttle:20,1')->name('company-profile.update');
        Route::get('companies/{company}/members', [CompanyMembershipController::class, 'index'])->name('company-members.index');
        Route::post('companies/{company}/members', [CompanyMembershipController::class, 'store'])
            ->middleware('throttle:20,1')->name('company-members.store');
        Route::patch('companies/{company}/members/{member}', [CompanyMembershipController::class, 'update'])
            ->whereNumber('member')->middleware('throttle:20,1')->name('company-members.update');

        Route::get('companies/{company}/invitations', [CompanyInvitationController::class, 'index'])->name('company-invitations.index');
        Route::post('companies/{company}/invitations', [CompanyInvitationController::class, 'store'])
            ->middleware('throttle:10,1')->name('company-invitations.store');
        Route::delete('companies/{company}/invitations/{invitation}', [CompanyInvitationController::class, 'destroy'])
            ->whereNumber('invitation')->middleware('throttle:20,1')->name('company-invitations.destroy');
        Route::get('my-company-invitations', [CompanyInvitationController::class, 'inbox'])->name('my-company-invitations.index');
        Route::post('my-company-invitations/{invitation}/accept', [CompanyInvitationController::class, 'accept'])
            ->whereNumber('invitation')->middleware('throttle:20,1')->name('my-company-invitations.accept');
        Route::get('companies/{company}/activity', \App\Http\Controllers\RecruiterActivityController::class)->name('recruiter-activity.index');
        Route::get('companies/{company}/dashboard', RecruiterDashboardController::class)->name('recruiter-dashboard.show');

        Route::post('jobs/{job}/report', [\App\Http\Controllers\JobReportController::class, 'store'])
            ->middleware('throttle:5,1')->name('jobs.report');
        Route::middleware('can:access-platform-admin')->prefix('platform-admin')->name('platform-admin.')->group(function () {
            Route::get('/', \App\Http\Controllers\PlatformAdminController::class)->name('index');
            Route::get('companies', [\App\Http\Controllers\PlatformModerationController::class, 'companies'])->name('companies');
            Route::patch('companies/{company}/google-place', [\App\Http\Controllers\CompanyGoogleController::class, 'update'])
                ->middleware(['password.confirm', 'throttle:10,1'])->name('google-place');
            Route::patch('companies/{company}/verification', [\App\Http\Controllers\PlatformModerationController::class, 'verify'])->middleware('throttle:30,1')->name('verify');
            Route::get('jobs', [\App\Http\Controllers\PlatformModerationController::class, 'jobs'])->name('jobs');
            Route::get('jobs/{job}', [\App\Http\Controllers\PlatformModerationController::class, 'job'])->withTrashed()->name('job');
            Route::patch('jobs/{job}/hold', [\App\Http\Controllers\PlatformModerationController::class, 'hold'])->withTrashed()->middleware('throttle:30,1')->name('hold');
            Route::get('reports', [\App\Http\Controllers\PlatformModerationController::class, 'reports'])->name('reports');
            Route::patch('reports/{report}', [\App\Http\Controllers\PlatformModerationController::class, 'resolve'])->middleware('throttle:30,1')->name('resolve');
            Route::get('payments', [\App\Http\Controllers\PaymentController::class, 'admin'])->middleware('password.confirm')->name('payments');
            Route::post('payments/default', [\App\Http\Controllers\PaymentController::class, 'setDefault'])->middleware(['password.confirm','throttle:10,1'])->name('payments.default');
            Route::get('audit', [\App\Http\Controllers\PlatformModerationController::class, 'audit'])->name('audit');
        });
        Route::resource("job.application", JobApplicationController::class)->only("create", "store");

        Route::resource("my-job-applications", MyJobApplicationController::class)->only("index", "destroy");
        Route::get('my-job-applications/{my_job_application}/history', [MyJobApplicationController::class, 'history'])
            ->name('my-job-applications.history');
        Route::patch('my-job-applications/{my_job_application}/withdraw', [MyJobApplicationController::class, 'withdraw'])
            ->name('my-job-applications.withdraw');

        Route::resource("employer", EmployerController::class)->only("create", "store"); 
        Route::get('my-interviews', [InterviewController::class, 'index'])->name('interviews.index');
        Route::get('job-applications/{jobApplication}/interviews', [InterviewController::class, 'show'])->name('interviews.show');
        Route::post('job-applications/{jobApplication}/interviews', [InterviewController::class, 'store'])
            ->middleware('throttle:30,1')->name('interviews.store');
        Route::patch('job-applications/{jobApplication}/interviews/{interview}', [InterviewController::class, 'update'])
            ->whereNumber('interview')->middleware('throttle:30,1')->name('interviews.update');
        Route::patch('job-applications/{jobApplication}/interviews/{interview}/cancel', [InterviewController::class, 'cancel'])
            ->whereNumber('interview')->middleware('throttle:30,1')->name('interviews.cancel');
        Route::patch('job-applications/{jobApplication}/interviews/{interview}/complete', [InterviewController::class, 'complete'])
            ->whereNumber('interview')->middleware('throttle:30,1')->name('interviews.complete');
        Route::get('job-applications/{jobApplication}/review', [ApplicationReviewController::class, 'show'])
            ->name('job-applications.review');
        Route::post('job-applications/{jobApplication}/notes', [ApplicationReviewController::class, 'note'])
            ->middleware('throttle:30,1')->name('job-applications.notes.store');
        Route::put('job-applications/{jobApplication}/evaluation', [ApplicationReviewController::class, 'evaluate'])
            ->middleware('throttle:30,1')->name('job-applications.evaluation.save');
        Route::patch('employer-job-post/{job}/applications/bulk-status', [ApplicationStatusController::class, 'bulk'])
            ->middleware('throttle:10,1')->name('employer-job-post.applications.bulk-status');

        Route::patch('job-applications/{jobApplication}/status', [ApplicationStatusController::class, 'update'])
            ->middleware('throttle:60,1')->name('job-applications.status.update');
        Route::get("job-applications/{jobApplication}/cv", CvDownloadController::class)->name("job-applications.cv.download");

        Route::get('companies/{company}/recruitment-reports', [RecruitmentReportController::class, 'index'])->name('recruitment-reports.index');
        Route::post('companies/{company}/recruitment-reports', [RecruitmentReportController::class, 'store'])
            ->middleware('throttle:5,1')->name('recruitment-reports.store');
        Route::get('recruitment-reports/{report}', [RecruitmentReportController::class, 'show'])
            ->name('recruitment-reports.show');
        Route::get('recruitment-reports/{report}/download', [RecruitmentReportController::class, 'download'])
            ->name('recruitment-reports.download');

        Route::get('recruiting-companies', [RecruitingCompanyController::class, 'index'])->name('recruiting-companies.index');
        Route::resource("employer-job-post", EmployerJobPostController::class)
            ->except("show"); 
        
        Route::get(
                'employer-job-post/{job}/applications',
                [EmployerJobPostController::class, 'applications']
            )
            // ->middleware('employer-check')
            ->withTrashed()
            ->name('employer-job-post.applications');
        
        Route::get('employer-job-post/{job}/preview', [JobLifecycleController::class, 'preview'])
            ->withTrashed()->name('employer-job-post.preview');
        Route::patch('employer-job-post/{job}/submit-review', [JobLifecycleController::class, 'submit'])
            ->middleware('throttle:30,1')->name('employer-job-post.submit-review');
        Route::patch('employer-job-post/{job}/reject', [JobLifecycleController::class, 'reject'])
            ->middleware('throttle:30,1')->name('employer-job-post.reject');
        Route::patch('employer-job-post/{job}/cancel-review', [JobLifecycleController::class, 'cancel'])
            ->middleware('throttle:30,1')->name('employer-job-post.cancel-review');
        Route::post('employer-job-post/{job}/duplicate', [JobLifecycleController::class, 'duplicate'])
            ->withTrashed()->middleware('throttle:15,1')->name('employer-job-post.duplicate');
        Route::patch('employer-job-post/{job}/publish', [JobLifecycleController::class, 'publish'])
            ->middleware('throttle:30,1')->name('employer-job-post.publish');
        Route::patch('employer-job-post/{job}/close', [JobLifecycleController::class, 'close'])
            ->name('employer-job-post.close');
        
        Route::patch('employer-job-post/{job}/restore', [EmployerJobPostController::class, 'restore'])
            // ->middleware('employer-check')
            ->withTrashed()
            ->name('employer-job-post.restore');
    });

    Route::controller(ProfileController::class)
        ->prefix('profile')
        ->name('profile.')
        ->group(function () {

            Route::get('/', 'edit')
                ->name('edit');

            Route::patch('/', 'update')
                ->middleware('throttle:10,1')
                ->name('update');

            Route::delete('/avatar', 'destroyAvatar')
                ->name('avatar.destroy');
        });
});

Route::prefix('spa-auth')->middleware('guest')->group(function () {
    Route::post('login', [AuthController::class, 'store'])->middleware('throttle:login');
    Route::post('register', [RegistrationController::class, 'store'])->middleware('throttle:registration');
    Route::post('two-factor', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:two-factor-challenge');
});
Route::delete('spa-auth/logout', [AuthController::class, 'destroy'])->middleware(['auth', 'auth.session']);

Route::prefix('spa-auth')->group(function () {
    Route::get('providers', fn () => response()->json(['data' => collect(SocialController::PROVIDERS)->filter(fn ($p) => SocialController::available($p))->values()]));
    Route::post('locale', [\App\Http\Controllers\LocaleController::class, 'update'])->middleware(['auth.session','throttle:20,1']);
    Route::middleware('guest')->group(function () {
        Route::post('social/{provider}/login', [SocialController::class, 'login'])->whereIn('provider', SocialController::PROVIDERS)->middleware('throttle:social')->block(30,10);
        Route::post('social/{provider}/signup', [SocialController::class, 'signup'])->whereIn('provider', SocialController::PROVIDERS)->middleware('throttle:social')->block(30,10);
        Route::get('social-signup', [SocialSignupController::class, 'email']);
        Route::post('social-signup/email', [SocialSignupController::class, 'send'])->middleware('throttle:social-email')->block(30,10);
        Route::post('social-signup/finish', [SocialSignupController::class, 'store'])->middleware('throttle:registration')->block(30,10);
        Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:password-email');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:password-reset');
    });
    Route::middleware(['auth','auth.session'])->group(function () {
        Route::post('confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:password-confirmation');
        Route::post('verify-email', [EmailVerificationController::class, 'send'])->middleware('throttle:verification-resend');
    });
});
