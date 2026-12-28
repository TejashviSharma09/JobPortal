<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\JobReport;
use App\Models\Interview;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\CompanyRecruitmentQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class SpaController
{
    private function page($paginator, callable $map)
    {
        return response()->json(['data' => $paginator->getCollection()->map($map)->values(),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()]]);
    }

    public function session(Request $request)
    {
        $user = $request->user();
        $roles = ['candidate'];
        if ($user->activeRecruitingCompanies()->exists()) $roles[] = 'recruiter';
        if (Gate::forUser($user)->allows('access-platform-admin')) $roles[] = 'admin';
        return response()->json(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => $roles]]);
    }

    public function company(Company $company)
    {
        abort_unless($company->jobs()->publiclyVisible()->exists(), 404);
        return response()->json(['data' => ['id' => $company->id, 'name' => $company->name, 'description' => $company->description]]);
    }

    public function profile(Request $request)
    {
        $profile = $request->user()->candidateProfile()->first();
        return response()->json(['data' => ['headline' => $profile?->headline, 'experience_months' => $profile?->experience_months, 'visibility' => $profile?->visibility?->value ?? 'private']]);
    }

    public function resumes(Request $request)
    {
        $resumes = $request->user()->resumes()->orderByDesc('resumes.id')->limit(20)->get();
        return response()->json(['data' => $resumes->map(fn ($resume) => ['id' => $resume->id, 'name' => $resume->original_name, 'size' => $resume->size_bytes])->values()]);
    }

    public function applications(Request $request)
    {
        Gate::authorize('viewAny', JobApplication::class);
        $rows = $request->user()->jobApplications()->with(['job' => fn ($query) => $query->tenantResolved()->select('id', 'title')])->latest()->orderByDesc('id')->paginate(15);
        return $this->page($rows, fn ($row) => ['id' => $row->id, 'title' => $row->job?->title, 'status' => $row->status->value, 'can_withdraw' => $row->status->canWithdraw(), 'created_at' => $row->created_at?->toISOString()]);
    }

    public function interviews(Request $request)
    {
        $rows = Interview::query()->scheduled()->whereHas('application', fn ($query) => $query->where('user_id', $request->user()->id))->orderBy('starts_at')->orderBy('id')->paginate(15);
        return $this->page($rows, fn ($row) => ['id' => $row->id, 'starts_at' => $row->starts_at?->toISOString(), 'ends_at' => $row->ends_at?->toISOString(), 'timezone' => $row->timezone, 'status' => $row->status->value]);
    }

    public function notifications(Request $request)
    {
        return $this->page($request->user()->notifications()->latest()->paginate(15), fn ($row) => [
            'id' => $row->id, 'type' => class_basename($row->type), 'read_at' => $row->read_at?->toISOString(), 'created_at' => $row->created_at?->toISOString(),
        ]);
    }

    public function readNotification(Request $request, string $notification)
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();
        return response()->noContent();
    }

    public function unsave(Request $request, int $job)
    {
        $request->user()->savedJobs()->where('job_id', $job)->delete();
        return response()->noContent();
    }

    public function companies(Request $request)
    {
        $rows = $request->user()->activeRecruitingCompanies()->orderBy('companies.id')->paginate(15, ['companies.id', 'companies.name']);
        return $this->page($rows, fn ($company) => ['id' => $company->id, 'name' => $company->name]);
    }

    public function recruiterJobs(Request $request, Company $company, CompanyRecruitmentQueries $queries)
    {
        return $this->page($queries->jobs($request->user(), $company), fn ($job) => [
            'id' => $job->id, 'title' => $job->title, 'status' => $job->status->value, 'archived' => $job->trashed(), 'applications' => $job->job_applications_count,
            'can_submit' => $request->user()->can('submitForApproval', $job), 'can_close' => $request->user()->can('close', $job),
        ]);
    }

    public function recruiterApplications(Request $request, Company $company, CompanyRecruitmentQueries $queries)
    {
        return $this->page($queries->applications($request->user(), $company), fn ($row) => [
            'id' => $row->id, 'job_id' => $row->job_id, 'title' => $row->job?->title, 'candidate' => $row->user?->name, 'status' => $row->status->value,
            'transitions' => $request->user()->can('transitionStatus', $row) ? array_map(fn ($status) => $status->value, $row->status->recruiterTransitions()) : [],
        ]);
    }

    public function counts(Request $request, Company $company, CompanyRecruitmentQueries $queries)
    {
        return response()->json(['data' => $queries->cachedCompanyCounts($request->user(), $company)]);
    }

    public function paymentHistory(Company $company)
    {
        Gate::authorize('update', $company);
        return $this->page(PaymentOrder::where('company_id', $company->id)->latest()->paginate(20), fn ($order) => [
            'id' => $order->id, 'gateway' => $order->gateway, 'status' => $order->status, 'currency' => $order->currency, 'paid_at' => $order->paid_at?->toISOString(),
        ]);
    }

    public function admin()
    {
        Gate::authorize('access-platform-admin');
        return response()->json(['data' => [
            'users' => User::count(), 'companies' => Company::count(), 'open_reports' => JobReport::where('status', 'open')->count(),
            'held_jobs' => Job::withTrashed()->whereNotNull('moderation_blocked_at')->count(), 'verified_companies' => Company::whereNotNull('verified_at')->count(),
        ]]);
    }
}
