<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use App\Models\User;
use App\Services\JobSearchFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SavedSearchController extends Controller
{
    public function index(Request $request)
    {
        $searches = SavedSearch::where('user_id', $request->user()->id)->latest('id')->paginate(15);

        return response()->view('discovery.saved-searches', compact('searches'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'alerts_enabled' => ['sometimes', 'boolean']]);
        $filters = JobSearchFilters::validate($request->all());
        if (!$filters) {
            throw ValidationException::withMessages(['search' => __('Choose at least one filter before saving a search.')]);
        }
        DB::transaction(function () use ($request, $data, $filters) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail(), 403);
            if (SavedSearch::where('user_id', $user->id)->count() >= 20) {
                throw ValidationException::withMessages(['name' => __('You can save up to 20 searches.')]);
            }
            $enabled = $request->boolean('alerts_enabled');
            $search = new SavedSearch;
            $search->forceFill([
                'user_id' => $user->id, 'name' => $data['name'], 'filters' => $filters,
                'alerts_enabled' => $enabled, 'revision' => 1,
                'last_checked_at' => now(), 'next_alert_at' => $enabled ? now()->addDay() : null,
            ])->saveOrFail();
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('saved-searches.index')->with('success', __('Search saved.'));
    }

    public function update(Request $request, int $search)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'alerts_enabled' => ['required', 'boolean'],
            'revision' => ['required', 'integer', 'between:1,4294967294'],
        ]);
        DB::transaction(function () use ($request, $search, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail(), 403);
            $record = SavedSearch::where('user_id', $user->id)->whereKey($search)->lockForUpdate()->firstOrFail();
            if ($record->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => __('Search changed. Reload and try again.')]);
            }
            $enabled = $request->boolean('alerts_enabled');
            if ($enabled !== $record->alerts_enabled) {
                $record->last_checked_at = now();
                $record->next_alert_at = $enabled ? now()->addDay() : null;
                $record->last_match_count = null;
            }
            $record->forceFill(['name' => $data['name'], 'alerts_enabled' => $enabled, 'revision' => $record->revision + 1])->saveOrFail();
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('saved-searches.index')->with('success', __('Search updated.'));
    }

    public function destroy(Request $request, int $search)
    {
        DB::transaction(function () use ($request, $search) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->hasVerifiedEmail(), 403);
            SavedSearch::where('user_id', $user->id)->whereKey($search)->lockForUpdate()->firstOrFail()->deleteOrFail();
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('saved-searches.index')->with('success', __('Search removed.'));
    }
}
