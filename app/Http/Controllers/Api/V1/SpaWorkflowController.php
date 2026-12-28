<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\{AuditEntry, Company, CompanyInvitation, Job, JobApplication, JobReport, Location, SavedSearch, Skill};
use App\Services\JobRecommendations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SpaWorkflowController
{
    private function data($data)
    {
        return response()->json(['data' => $data]);
    }

    private function page($rows, callable $map)
    {
        return response()->json(['data' => $rows->getCollection()->map($map)->values(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]]);
    }

    public function catalog()
    {
        return $this->data(['categories' => Job::$categories,
            'skills' => Skill::orderBy('name')->limit(100)->get(['id','name']),
            'locations' => Location::orderBy('city')->limit(100)->get()->map(fn ($l) => ['id' => $l->id, 'name' => $l->display_name])]);
    }

    public function manageJob(Request $request, Job $job)
    {
        Gate::authorize('viewApplications', $job);
        $actor = $request->user();
        return $this->data(['id' => $job->id, 'company_id' => $job->company_id, 'title' => $job->title,
            'description' => $job->description, 'location' => $job->location, 'location_id' => $job->location_id,
            'salary' => $job->salary, 'structured_salary' => $job->hasStructuredSalaryData(),
            'category' => $job->category, 'experience' => $job->experience?->value,
            'work_arrangement' => $job->work_arrangement?->value, 'employment_type' => $job->employment_type?->value,
            'skills' => $job->skills()->get(['skills.id','skills.name']),
            'status' => $job->status->value, 'review_version' => $job->review_version,
            'archived' => $job->trashed(), 'can_edit' => $actor->can('update', $job), 'can_publish' => $actor->can('publish', $job),
            'can_archive' => $actor->can('delete', $job), 'can_restore' => $actor->can('restore', $job),
            'can_duplicate' => $actor->can('duplicate', $job), 'can_submit' => $actor->can('submitForApproval', $job)]);
    }

    public function candidateHistory(Request $request)
    {
        $profile = $request->user()->candidateProfile()->first();
        $map = fn ($row, $a, $b) => ['id' => $row->id, 'first' => $row->{$a}, 'second' => $row->{$b},
            'started_on' => $row->started_on?->format('Y-m-d'), 'ended_on' => $row->ended_on?->format('Y-m-d')];
        return $this->data(['education' => $profile?->educations()->orderByDesc('id')->limit(20)->get()->map(fn ($r) => $map($r,'institution','qualification')) ?? [],
            'work' => $profile?->workExperiences()->orderByDesc('id')->limit(20)->get()->map(fn ($r) => $map($r,'employer','title')) ?? [],
            'skills' => $profile?->skills()->get(['skills.id','skills.name']) ?? [],
            'location_id' => $profile?->location_id, 'location_name' => $profile?->location?->display_name,
            'recommendations_enabled' => $profile?->recommendations_enabled ?? false]);
    }

    public function applicationHistory(JobApplication $jobApplication)
    {
        Gate::authorize('viewHistory', $jobApplication);
        return $this->page($jobApplication->statusHistory()->latest('id')->paginate(20), fn ($r) => [
            'id' => $r->id, 'from' => $r->from_status?->value, 'to' => $r->to_status->value,
            'occurred_at' => $r->occurred_at?->toISOString()]);
    }

    public function savedSearches(Request $request)
    {
        return $this->page(SavedSearch::where('user_id',$request->user()->id)->latest('id')->paginate(15), fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'filters' => (object) $r->filters, 'alerts_enabled' => $r->alerts_enabled, 'revision' => $r->revision]);
    }

    public function recommendations(Request $request, JobRecommendations $recommendations)
    {
        $profile = $request->user()->candidateProfile()->first();
        if (!$profile) return response()->json(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0]]);
        return $this->page($recommendations->page($profile), fn ($j) => ['id' => $j->id, 'title' => $j->title, 'match_count' => $j->match_count]);
    }

    public function review(Request $request, JobApplication $jobApplication)
    {
        Gate::authorize('viewRecruitmentDetails', $jobApplication);
        $own = $jobApplication->evaluations()->where('reviewer_id', $request->user()->id)->first();
        return $this->data(['can_review' => $request->user()->can('reviewCandidate', $jobApplication),
            'notes' => $jobApplication->recruiterNotes()->with('author:id,name')->latest('id')->limit(20)->get()->map(fn ($r) => ['id' => $r->id, 'body' => $r->body, 'author' => $r->author?->name]),
            'evaluation' => $own ? ['technical_score' => $own->technical_score, 'experience_score' => $own->experience_score, 'communication_score' => $own->communication_score,
                'recommendation' => $own->recommendation->value, 'summary' => $own->summary, 'revision' => $own->revision] : null]);
    }

    public function interviews(Request $request, JobApplication $jobApplication)
    {
        $candidate = $request->user()->can('viewHistory', $jobApplication);
        if (!$candidate) Gate::authorize('viewRecruitmentDetails', $jobApplication);
        $rows = $jobApplication->interviews()->latest('id')->paginate(10);
        $result = $this->page($rows, fn ($r) => ['id' => $r->id, 'status' => $r->status->value, 'starts_at' => $r->starts_at?->toISOString(), 'ends_at' => $r->ends_at?->toISOString(),
            'timezone' => $r->timezone, 'location' => $r->location, 'revision' => $r->revision]);
        $body = $result->getData(true);
        $body['can_manage'] = !$candidate && $request->user()->can('reviewCandidate', $jobApplication);
        return response()->json($body);
    }

    public function company(Company $company)
    {
        Gate::authorize('update', $company);
        return $this->data($company->only(['id','name','website','description']));
    }

    public function members(Request $request, Company $company)
    {
        Gate::authorize('manageRecruiters', $company);
        return $this->page($company->memberships()->with('user:id,name,email')->orderBy('id')->paginate(20), fn ($r) => [
            'id' => $r->id,'name' => $r->user?->name,'email' => $r->user?->email,'role' => $r->role->value,'status' => $r->status->value,
            'can_manage' => $request->user()->can('manageMember', [$company,$r]),
            'can_assign_admin' => $request->user()->can('manageOwnership',$company)]);
    }

    public function invitations(Company $company)
    {
        Gate::authorize('manageRecruiters', $company);
        return $this->page($company->invitations()->latest('id')->paginate(20), fn ($r) => ['id' => $r->id, 'email' => $r->email, 'role' => $r->role->value, 'pending' => $r->isPending()]);
    }

    public function inbox(Request $request)
    {
        return $this->page(CompanyInvitation::pending()->where('email_key', CompanyInvitation::emailKey($request->user()->email))->with('company:id,name')->latest('id')->paginate(20), fn ($r) => ['id' => $r->id,'company' => $r->company?->name,'role' => $r->role->value]);
    }

    public function adminCompanies()
    {
        Gate::authorize('access-platform-admin');
        return $this->page(Company::latest('id')->paginate(20), fn ($r) => ['id' => $r->id,'name' => $r->name,'verified' => $r->verified_at !== null,'revision' => $r->verification_revision]);
    }
    public function adminJobs()
    {
        Gate::authorize('access-platform-admin');
        return $this->page(Job::withTrashed()->latest('id')->paginate(20), fn ($r) => ['id' => $r->id,'title' => $r->title,'blocked' => $r->moderation_blocked_at !== null,'revision' => $r->moderation_revision,'archived' => $r->trashed()]);
    }
    public function adminReports()
    {
        Gate::authorize('access-platform-admin');
        return $this->page(JobReport::with('job:id,title')->latest('id')->paginate(20), fn ($r) => ['id' => $r->id,'title' => $r->job?->title,'reason' => $r->reason,'status' => $r->status]);
    }
    public function audit()
    {
        Gate::authorize('access-platform-admin');
        return $this->page(AuditEntry::latest('id')->paginate(30), fn ($r) => ['id' => $r->id,'action' => $r->action,'company_id' => $r->company_id,'occurred_at' => $r->occurred_at?->toISOString()]);
    }
}
