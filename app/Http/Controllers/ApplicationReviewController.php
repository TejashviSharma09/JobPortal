<?php

namespace App\Http\Controllers;

use App\Actions\ReviewJobApplication;
use App\Http\Requests\SaveApplicationEvaluationRequest;
use App\Http\Requests\StoreApplicationNoteRequest;
use App\Models\JobApplication;
use Illuminate\Http\Request;

class ApplicationReviewController extends Controller
{
    public function show(Request $request, JobApplication $jobApplication)
    {
        $this->authorize('viewRecruitmentDetails', $jobApplication);
        $jobApplication->load(['job:id,title,company_id,deleted_at', 'user:id,name']);
        $notes = $jobApplication->recruiterNotes()->with('author:id,name')
            ->latest('id')->paginate(10, ['*'], 'notes_page')->withQueryString();
        $evaluations = $jobApplication->evaluations()->with('reviewer:id,name')
            ->orderByDesc('id')->paginate(10, ['*'], 'evaluations_page')->withQueryString();
        $ownEvaluation = $jobApplication->evaluations()->where('reviewer_id', $request->user()->id)->first();
        $history = $jobApplication->statusHistory()->with('actor:id,name')
            ->latest('id')->paginate(20, ['*'], 'history_page')->withQueryString();

        return response()->view('employer_job_post.application-review', [
            'application' => $jobApplication, 'notes' => $notes, 'evaluations' => $evaluations,
            'ownEvaluation' => $ownEvaluation, 'history' => $history,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function note(StoreApplicationNoteRequest $request, JobApplication $jobApplication, ReviewJobApplication $action)
    {
        $action->note($request->user(), $jobApplication, $request->validated('body'));

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('job-applications.review', $jobApplication)->with('success', __('Recruiter note added.'));
    }

    public function evaluate(SaveApplicationEvaluationRequest $request, JobApplication $jobApplication, ReviewJobApplication $action)
    {
        $action->evaluate($request->user(), $jobApplication, $request->validated());

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return to_route('job-applications.review', $jobApplication)->with('success', __('Evaluation saved.'));
    }
}
