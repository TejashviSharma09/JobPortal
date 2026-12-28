<?php

namespace App\Http\Controllers;

use App\Http\Requests\CandidateHistoryRequest;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CandidateHistoryController extends Controller
{
    public function store(CandidateHistoryRequest $request, string $kind)
    {
        DB::transaction(function () use ($request, $kind) {
            $user = $this->lockedActor($request);
            $profile = $user->candidateProfile()->firstOrNew([]);
            if (!$profile->exists && !$profile->saveOrFail()) {
                throw new RuntimeException('Candidate profile could not be saved.');
            }

            $entries = $this->entries($profile, $kind);
            if ($entries->count() >= 20) {
                throw ValidationException::withMessages(['history' => __('You can save up to 20 entries per section.')]);
            }
            if (!$entries->make($request->validated())->saveOrFail()) {
                throw new RuntimeException('Candidate history could not be saved.');
            }
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('candidate-profile.edit')->with('success', __('History entry added.'));
    }

    public function update(CandidateHistoryRequest $request, string $kind, int $entry)
    {
        DB::transaction(function () use ($request, $kind, $entry) {
            $profile = $this->lockedActor($request)->candidateProfile()->firstOrFail();
            $record = $this->entries($profile, $kind)->findOrFail($entry);
            if (!$record->fill($request->validated())->saveOrFail()) {
                throw new RuntimeException('Candidate history could not be saved.');
            }
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('candidate-profile.edit')->with('success', __('History entry updated.'));
    }

    public function destroy(Request $request, string $kind, int $entry)
    {
        DB::transaction(function () use ($request, $kind, $entry) {
            $profile = $this->lockedActor($request)->candidateProfile()->firstOrFail();
            if (!$this->entries($profile, $kind)->findOrFail($entry)->delete()) {
                throw new RuntimeException('Candidate history could not be removed.');
            }
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('candidate-profile.edit')->with('success', __('History entry removed.'));
    }

    private function lockedActor(Request $request): User
    {
        $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($user->hasVerifiedEmail(), 403);

        return $user;
    }

    private function entries(CandidateProfile $profile, string $kind): HasMany
    {
        return match ($kind) {
            'education' => $profile->educations(),
            'work' => $profile->workExperiences(),
        };
    }
}
