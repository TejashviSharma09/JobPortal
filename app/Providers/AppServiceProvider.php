<?php

namespace App\Providers;

use App\Models\User;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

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
