<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        // Fail fast on accidental N+1 queries in development and tests.
        Model::preventLazyLoading($this->app->environment(['local', 'testing']));

        RateLimiter::for("login", function(Request $request) {
                $email = $request->input("email"); 

                $email = is_string($email) ? Str::lower(trim(($email))) : "";

                return [
                    Limit::perMinute(30)->by("ip:{$request->ip()}"), 
                    Limit::perMinute(5)->by("login:".hash("sha256", "{$email}|{$request->ip()}"))
                ];
        }); 
    }
}
