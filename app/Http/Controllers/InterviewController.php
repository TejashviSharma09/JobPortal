<?php

namespace App\Http\Controllers;

use App\Actions\ManageInterview;
use App\Http\Requests\InterviewOutcomeRequest;
use App\Http\Requests\InterviewSlotRequest;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Notifications\InterviewReminder;
use App\Services\InterviewSlot;
use Illuminate\Http\Request;

class InterviewController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $interviews = Interview::query()->scheduled()
            ->where(function ($query) use ($user) {
                $query->whereHas('application', fn ($app) => $app->where('user_id', $user->id))
                    ->orWhere(function ($organizer) use ($user) {
                        $organizer->where('interviewer_id', $user->id)
                            ->whereHas('application.job', fn ($job) => $job->tenantResolved()
                                ->whereHas('company.memberships', fn ($membership) =>
                                    $membership->recruiting()->where('user_id', $user->id)));
                    });
            })
            ->orderBy('starts_at')->orderBy('id')->paginate(15);
        $keys = $interviews->getCollection()->mapWithKeys(fn ($interview) =>
            [$interview->id => InterviewReminder::key($interview->id, $interview->revision, $user->id)]);
        $received = $user->notifications()->whereIn('id', $keys->values())->pluck('id')->all();

        return response()->view('interviews.index', compact('interviews', 'keys', 'received'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, JobApplication $jobApplication)
    {
        $candidate = $request->user()->can('viewHistory', $jobApplication);
        if (!$candidate) {
            $this->authorize('viewRecruitmentDetails', $jobApplication);
        }
        $interviews = $jobApplication->interviews()->latest('id')->paginate(10);
        $active = $jobApplication->interviews()->scheduled()->first();

        return response()->view('interviews.show', [
            'application' => $jobApplication, 'candidate' => $candidate,
            'interviews' => $interviews, 'active' => $active,
            'canManage' => !$candidate && $request->user()->can('reviewCandidate', $jobApplication),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(InterviewSlotRequest $request, JobApplication $jobApplication, ManageInterview $action)
    {
        $check = $request->boolean('check_only');
        $action->schedule($request->user(), $jobApplication, InterviewSlot::from($request->validated()), $check);

        return $this->result($request, $jobApplication, $check, __('Interview scheduled.'));
    }

    public function update(InterviewSlotRequest $request, JobApplication $jobApplication, int $interview, ManageInterview $action)
    {
        $check = $request->boolean('check_only');
        $action->reschedule($request->user(), $jobApplication, $interview, (int) $request->validated('revision'), InterviewSlot::from($request->validated()), $check);

        return $this->result($request, $jobApplication, $check, __('Interview rescheduled.'));
    }

    public function cancel(InterviewOutcomeRequest $request, JobApplication $jobApplication, int $interview, ManageInterview $action)
    {
        $action->cancel($request->user(), $jobApplication, $interview, (int) $request->validated('revision'), $request->validated('reason'));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('interviews.show', $jobApplication)->with('success', __('Interview cancelled.'));
    }

    public function complete(InterviewOutcomeRequest $request, JobApplication $jobApplication, int $interview, ManageInterview $action)
    {
        $action->complete($request->user(), $jobApplication, $interview, (int) $request->validated('revision'), (int) $request->validated('rating'), $request->validated('feedback'));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('interviews.show', $jobApplication)->with('success', __('Interview feedback recorded.'));
    }

    private function result(Request $request, JobApplication $application, bool $check, string $message)
    {
        if ($check) {
            $message = __('Both participants are available in JobPortal for this slot. Availability is checked again when booking.');
            return $request->expectsJson() ? response()->json(['available' => true, 'message' => $message])
                : to_route('interviews.show', $application)->withInput($request->except('check_only'))->with('success', $message);
        }

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('interviews.show', $application)->with('success', $message);
    }
}
