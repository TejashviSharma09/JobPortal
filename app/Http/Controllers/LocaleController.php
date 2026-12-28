<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Localization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validateWithBag('preferences', [
            'locale' => ['required', 'string', Rule::in(array_keys(Localization::locales()))],
            'timezone' => ['required', 'string', Rule::in(\DateTimeZone::listIdentifiers())],
        ]);

        // Only own preferences; no request-supplied target user or redirect URL.
        if ($request->user()) {
            DB::transaction(function () use ($request, $data) {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                $user->forceFill(['locale' => $data['locale'], 'timezone' => $data['timezone']])->saveOrFail();
            });
        }

        $request->session()->put(['locale' => $data['locale'], 'display_timezone' => $data['timezone']]);

        // Explicit same-origin landing page avoids open redirects from Referer.
        if ($request->is('spa-auth/*')) return response()->noContent();
        return to_route('jobs.index');
    }
}
