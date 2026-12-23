<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;

class PlatformAdminController extends Controller
{
    public function __invoke()
    {
        $this->authorize('access-platform-admin');

        // Aggregate operational summary only. No tenant-level records or CVs.
        return response()->view('platform-admin.index', [
            'userCount' => User::count(),
            'companyCount' => Company::count(),
        ])->header('Cache-Control', 'private, no-store');
    }
}