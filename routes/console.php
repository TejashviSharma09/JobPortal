<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Scheduler mutexes must be on a shared, non-evictable store, not the
// business cache instance. Database is the default; redis_coordination is optional.
Schedule::useCache(config('recruitment.coordination_store'));

if (config('recruitment.scheduler_enabled')) {
    if (config('recruitment.scheduler_heartbeat')) {
        // Each scheduler container writes its own marker, never a shared volume.
        Schedule::call(fn () => touch(sys_get_temp_dir().'/jobportal-scheduler-heartbeat'))
            ->name('compose:scheduler-heartbeat')->everyMinute();
    }

    Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('api_idempotency_keys')->where('expires_at', '<=', now())->delete())
        ->name('api-idempotency:prune')->hourly()->onOneServer()->withoutOverlapping(10);
    Schedule::command('search:reindex-public-jobs')->daily()->onOneServer()->withoutOverlapping(60);
    Schedule::command('payments:reconcile')->everyMinute()->onOneServer()->withoutOverlapping(5);
    Schedule::command('calendar:dispatch')->everyMinute()->onOneServer()->withoutOverlapping(5);
    Schedule::command('webhooks:dispatch')->everyMinute()->onOneServer()->withoutOverlapping(5);
    Schedule::command('search:dispatch-recommendations')->hourly()->onOneServer()->withoutOverlapping(30);
    Schedule::command('search:dispatch-alerts')->hourly()->onOneServer()->withoutOverlapping(30);
    Schedule::command('interviews:dispatch-reminders')->everyMinute()->onOneServer()->withoutOverlapping(10);
    Schedule::command('jobs:publish-due')->everyMinute()->onOneServer()->withoutOverlapping(10);
    Schedule::command('jobs:expire')->everyFiveMinutes()->onOneServer()->withoutOverlapping(10);
    Schedule::command('jobs:dispatch-digests')->dailyAt('08:00')->timezone('UTC')->onOneServer()->withoutOverlapping(60);
    Schedule::command('jobs:cleanup-reports')->dailyAt('03:00')->timezone('UTC')->onOneServer()->withoutOverlapping(120);
}

if (config('queue.default') === 'redis') {
    Schedule::command('horizon:snapshot')->everyFiveMinutes()
        ->withoutOverlapping(4)->onOneServer();
}
