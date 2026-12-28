<?php

namespace App\Http\Controllers;

use App\Http\Requests\JobPostRequest;
use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use Illuminate\Validation\Rule;
use App\Actions\JobLifecycle;
use App\Models\Category;
use App\Models\Job;
use App\Models\Location;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use App\Models\Company;
use App\Services\CompanyRecruitmentQueries;
use App\Services\RecruitmentCache;
 use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmployerJobPostController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, CompanyRecruitmentQueries $queries)
    {
        $company = $queries->selectCompany($request->user(), $request->query('company_id'));
        if (!$company) {
            return redirect()->route('recruiting-companies.index');
        }
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(JobStatus::class)],
            'archive' => ['nullable', Rule::in(['all', 'active', 'archived'])],
        ]);
        $jobs = $queries->jobs($request->user(), $company, 5, $filters)->appends(['company_id' => $company->id]);
        $counts = $queries->cachedCompanyCounts($request->user(), $company);

        $digest = $request->user()->recruitment_digest_enabled
            ? $request->user()->notifications()->where('type', \App\Notifications\DailyRecruitmentDigest::class)
                ->where('data->company_id', $company->id)->orderByDesc('data->day')->latest()->first()
            : null;

        return view('employer_job_post.index', compact('jobs', 'company', 'counts', 'filters', 'digest'));
    }

    public function applications(Job $job, Request $request, CompanyRecruitmentQueries $queries)
    {
        $this->authorize('viewApplications', $job);
        $filters = $request->validate(['status' => ['nullable', Rule::enum(ApplicationStatus::class)]]);
        $status = isset($filters['status']) ? ApplicationStatus::from($filters['status']) : null;
        $applications = $queries->jobApplications($request->user(), $job, $status);

        if ($request->ajax() && $request->expectsJson()) {
            return response()->json(['html' => view('employer_job_post.application-rows', compact('job', 'applications'))->render(),
                'next' => $applications->nextPageUrl()])->header('Cache-Control', 'private, no-store');
        }
        return response()->view('employer_job_post.applications', compact('job', 'applications', 'status'))->header('Cache-Control', 'private, no-store');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request, CompanyRecruitmentQueries $queries)
    {
        $company = $queries->selectCompany($request->user(), $request->query('company_id'));
        if (!$company) {
            return redirect()->route('recruiting-companies.index');
        }
        $this->authorize('create', [Job::class, $company]);

        return view('employer_job_post.create', [
            'company' => $company, 'skills' => Skill::orderBy('name')->limit(100)->get(), 'selectedSkills' => [], 'locations' => Location::orderBy('city')->limit(100)->get(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(JobPostRequest $request)
    {
        $company = $request->selectedCompany();
        DB::transaction(function () use ($request, $company) {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('create', [Job::class, $company]);
            $job = $company->jobs()->make();
            $job->creator()->associate($actor);
            $this->saveDetails($job, $request);
            \App\Services\AuditTrail::record($actor, $job->company_id, 'job.created', 'job', $job->id);
            $companyId = (int) $company->id;
            DB::afterCommit(fn () => app(RecruitmentCache::class)->invalidate('company:counts:'.$companyId));
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('employer-job-post.index', ['company_id' => $company->id])
            ->with('success', __('Draft job created. Submit for review or publish if authorized.'));
    }

    public function edit(Job $employerJobPost)
    {
        $this->authorize('update', $employerJobPost); 

        return view('employer_job_post.edit', [
            'job' => $employerJobPost,
            'selectedSkills' => $employerJobPost->skills()->pluck('skills.id')->all(),
            'skills' => Skill::orderBy('name')->limit(100)->get()->merge($employerJobPost->skills()->get())->unique('id')->sortBy('name'),
            'locations' => Location::orderBy('city')->limit(100)->get()->merge(
                Location::whereKey($employerJobPost->location_id ?? 0)->get()
            )->unique('id'),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(JobPostRequest $request, Job $employerJobPost)
    {
        // Re-fetch inside the transaction instead of trusting a stale bound resource.
        DB::transaction(function () use ($request, $employerJobPost) {
            abort_unless($employerJobPost->company_id && Company::query()->lockForUpdate()->find($employerJobPost->company_id), 403);
            $job = Job::query()->where('company_id', $employerJobPost->company_id)->lockForUpdate()->findOrFail($employerJobPost->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('update', $job);
            $this->saveDetails($job, $request);
            \App\Services\AuditTrail::record($actor, $job->company_id, 'job.updated', 'job', $job->id);
        });

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('employer-job-post.index', ['company_id' => $employerJobPost->company_id])
            ->with('success', __('Job updated successfully.'));
    }

    public function restore(Job $job, JobLifecycle $lifecycle, Request $request)
    {
        // $this->authorize('restore', $job);
        // $job->restore();
        DB::transaction(function () use ($job, $lifecycle, $request) {
            abort_unless($job->company_id && Company::query()->lockForUpdate()->find($job->company_id), 403);
            $job = Job::withTrashed()->where('company_id', $job->company_id)->lockForUpdate()->findOrFail($job->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('restore', $job);
            $lifecycle->retirePublicationForArchive($job, $job->deleted_at, $actor);
            if (!$job->restore()) {
                throw new \RuntimeException('Unable to restore job.');
            }
            \App\Services\AuditTrail::record($actor, $job->company_id, 'job.restored', 'job', $job->id);
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('employer-job-post.index', ['company_id' => $job->company_id])
            ->with('success', __('Job restored.'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Job $employerJobPost, JobLifecycle $lifecycle, Request $request)
    {
        // $this->authorize('delete', $employerJobPost); 
        // $employerJobPost->delete(); 
        DB::transaction(function () use ($employerJobPost, $lifecycle, $request) {
            abort_unless($employerJobPost->company_id && Company::query()->lockForUpdate()->find($employerJobPost->company_id), 403);
            $job = Job::query()->where('company_id', $employerJobPost->company_id)->lockForUpdate()->findOrFail($employerJobPost->id);
            $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            Gate::forUser($actor)->authorize('delete', $job);
            if (\App\Models\Interview::query()->scheduled()
                ->whereIn('job_application_id', $job->jobApplications()->select('job_applications.id'))
                ->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['status' => __('Cancel or complete scheduled interviews before archiving this job.')]);
            }
            $lifecycle->retirePublicationForArchive($job, now(), $actor);
            if (!$job->delete()) {
                throw new \RuntimeException('Unable to archive job.');
            }
            \App\Services\AuditTrail::record($actor, $job->company_id, 'job.archived', 'job', $job->id);
        }, 3);

        if ($request->is('api/v1/spa/*')) return response()->noContent();

        return redirect()->route('employer-job-post.index', ['company_id' => $employerJobPost->company_id])
            ->with('success', __('Job archived.'));
    }

    private function saveDetails(Job $job, JobPostRequest $request) : void {
        $data = $request->validated();
        $oldLocation = $job->location;
        $oldSalary = $job->salary;
        // Ownership and creator never come from the payload.
        $job->fill($request->safe()->only(['title', 'location', 'salary', 'description', 'experience', 'category']));
        $category = Category::firstOrCreate(['slug' => Str::slug($data['category'])], ['name' => $data['category']]);
        if ($category->name !== $data['category']) {
            throw ValidationException::withMessages(['category' => __('Conflicting category mapping. Contact the administrator.')]);
        }
        $job->categoryRecord()->associate($category);

        if (!empty($data['location_id'])) {
            $location = Location::findOrFail($data['location_id']);
            $job->locationRecord()->associate($location);
            $job->location = $location->display_name;
        } elseif ($job->location !== $oldLocation || array_key_exists('location_id', $data)) {
            $job->locationRecord()->dissociate();
        }

        // Existing structured compensation stays intact unless explicitly edited
        // in a later compensation workflow; never silently reinterpret legacy units.
        if ($job->exists && $job->hasStructuredSalaryData()) {
            if ((int) $oldSalary !== (int) $job->salary || !empty($data['currency']) || !empty($data['salary_period'])) {
                throw ValidationException::withMessages(['salary' => __('Structured compensation is preserved; use the existing salary value.')]);
            }
        } elseif (!empty($data['currency']) && !empty($data['salary_period'])) {
            $job->salary_min = $data['salary'];
            $job->salary_max = $data['salary_max'] ?? $data['salary'];
            $job->currency = strtoupper($data['currency']);
            $job->salary_period = $data['salary_period'];
        }

        foreach (['work_arrangement', 'employment_type'] as $field) {
            if (array_key_exists($field, $data)) {
                $job->{$field} = $data[$field];
            }
        }
        if (!$job->saveOrFail()) {
            throw new \RuntimeException('Unable to save job.');
        }
        if ($request->has('skills_present') || $request->has('skills')) {
            $job->skills()->sync($data['skills'] ?? []);
        }
    }
}
