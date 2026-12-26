<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (User $user): bool =>
            Gate::forUser($user)->allows('access-platform-admin'));
    }

    protected function authorization(): void
    {
        $this->gate();

        // No local-environment bypass. Use the existing fresh DB-backed
        // platform-admin gate; recruiter/owner/admin membership is not enough.
        Horizon::auth(fn (Request $request): bool =>
            $request->user() instanceof User
            && Gate::forUser($request->user())->allows('viewHorizon'));
    }
}
