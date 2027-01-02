<?php

namespace App\Providers;

use App\Models\User;
use App\Models\PersonalAccessToken;
use App\Services\Auth\AccountTokens;
use App\Services\Auth\LockedAuthCodeRepository;
use App\Services\Auth\LockedRefreshTokenRepository;
use Laravel\Passport\Passport;
use Laravel\Sanctum\Sanctum;
use App\Services\RecruitmentCache;
use App\Services\Auth\SessionSecurity;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

use Illuminate\Database\Eloquent\Model;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RecruitmentCache::class);
        $this->app->singleton(\Meilisearch\Client::class, fn () => new \Meilisearch\Client(
            config('scout.meilisearch.host'), config('scout.meilisearch.key'),
            new \GuzzleHttp\Client(['connect_timeout' => 2, 'timeout' => 5, 'allow_redirects' => false])
        ));
        Passport::ignoreRoutes();
        $this->app->bind(\Laravel\Passport\Bridge\AuthCodeRepository::class, LockedAuthCodeRepository::class);
        $this->app->bind(\Laravel\Passport\Bridge\RefreshTokenRepository::class, LockedRefreshTokenRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        // Explicit ID-only sync jobs re-read committed state; disable Scout's
        // automatic model serialization/observer writes.
        \App\Models\Job::disableSearchSyncing();
        \App\Models\Job::observe(\App\Observers\PublicJobSearchObserver::class);
        \App\Models\Job::observe(\App\Observers\JobSeoObserver::class);

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Passport::tokensCan([
            AccountTokens::PARTNER_JOBS => 'Read authorized company job listings',
            AccountTokens::PARTNER_STATUS => 'Read integration availability',
        ]);
        Passport::tokensExpireIn(new \DateInterval('PT15M'));
        Passport::clientCredentialsTokensExpireIn(new \DateInterval('PT10M'));
        Passport::refreshTokensExpireIn(new \DateInterval('P7D'));
        Passport::authorizationView('oauth.authorize');

        RateLimiter::for('partner-token', fn (Request $request) => Limit::perMinute(30)->by('partner:'.$request->ip()));
        RateLimiter::for('social-email', fn (Request $request) => [
            Limit::perMinute(5)->by('social-email:ip:'.$request->ip()),
            Limit::perHour(3)->by('social-email:address:'.hash('sha256', is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : 'invalid')),
        ]);
        RateLimiter::for('social', fn (Request $request) => Limit::perMinute(20)->by('social:'.$request->ip()));
        RateLimiter::for('private-api', fn (Request $request) => [
            Limit::perMinute(120)->by('private-api:ip:'.$request->ip()),
            Limit::perMinute(60)->by('private-api:account:'.($request->user()?->id ?? $request->ip())),
        ]);
        RateLimiter::for('api-write', fn (Request $request) => [
            Limit::perMinute(60)->by('api-write:ip:'.$request->ip()),
            Limit::perMinute(20)->by('api-write:user:'.$request->user()->id),
        ]);

        // Fail fast on accidental N1 queries in development and tests.
        Model::preventLazyLoading($this->app->environment(['local', 'testing']));

        // Register channels for CLI inspection and the active Reverb driver.
        // The auth endpoint also registers against its live driver in tests.
        if (config('broadcasting.default') === 'reverb') {
            require base_path('routes/channels.php');
        }

        // No global Gate::before bypass: platform privileges never imply company access.
        Gate::define('access-platform-admin', fn (User $user): bool =>
            $user->hasVerifiedEmail() && User::query()->whereKey($user->id)
                ->where('is_platform_admin', true)->whereNotNull('email_verified_at')->exists());

        RateLimiter::for('two-factor-challenge', function (Request $request) {
            $pending = $request->session()->get(SessionSecurity::PENDING, []);
            $id = $pending['user_id'] ?? 'guest';

            return [
                Limit::perMinute(30)->by('mfa-ip:'.$request->ip()),
                Limit::perMinute(5)->by('mfa-user:'.$id),
            ];
        });

        foreach (['password-confirmation', 'account-security'] as $name) {
            RateLimiter::for($name, fn (Request $request) => [
                Limit::perMinute(30)->by($name.':ip:'.$request->ip()),
                Limit::perMinute(5)->by($name.':user:'.$request->user()?->id),
            ]);
        }

        RateLimiter::for('google-reviews', fn (Request $request) => [
            Limit::perMinute(3)->by('google-reviews-ip:'.$request->ip()),
            Limit::perDay(max(1, config('google_maps.daily_requests')))->by('google-reviews-global'),
        ]);
        RateLimiter::for('public-api', fn (Request $request) =>
            Limit::perMinute(60)->by('public-api:'.$request->ip()));

        RateLimiter::for("login", function(Request $request) {
                $email = $request->input("email"); 

                $email = is_string($email) ? Str::lower(trim(($email))) : "";

                return [
                    Limit::perMinute(30)->by("ip:{$request->ip()}"), 
                    Limit::perMinute(5)->by("login:".hash("sha256", "{$email}|{$request->ip()}"))
                ];
        }); 

        RateLimiter::for('registration', fn (Request $request) =>
            Limit::perMinute(5)->by('registration:'.$request->ip()));

        foreach (['password-email' => [10, 3], 'password-reset' => [20, 5]] as $name => [$ipLimit, $emailLimit]) {
            RateLimiter::for($name, function (Request $request) use ($name, $ipLimit, $emailLimit) {
                $email = $request->input('email');
                $email = is_string($email) ? Str::lower(trim($email)) : '';

                return [
                    Limit::perMinute($ipLimit)->by($name.':ip:'.$request->ip()),
                    Limit::perMinute($emailLimit)->by($name.':email:'.hash('sha256', $email)),
                ];
            });
        }

        RateLimiter::for('verification-link', fn (Request $request) =>
            Limit::perMinute(10)->by('verification-link:'.$request->user()->id));
        RateLimiter::for('verification-resend', fn (Request $request) =>
            Limit::perMinute(3)->by('verification-resend:'.$request->user()->id));
    }
}
