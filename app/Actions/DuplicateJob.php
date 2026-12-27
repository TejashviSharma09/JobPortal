<?php

namespace App\Actions;

use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\RecruitmentCache;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class DuplicateJob
{
    public function execute(User $actor, Job $source): Job
    {
        return DB::transaction(function () use ($actor, $source) {
            abort_unless($source->company_id, 403);
            $company = Company::query()->lockForUpdate()->findOrFail($source->company_id);
            $source = Job::withTrashed()->where('company_id', $company->id)->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('duplicate', $source);

            // Explicit catalogue fields only; no workflow, dates, reviewer,
            // employer mapping, application snapshots or identity are copied.
            $copy = $company->jobs()->make();
            $copy->forceFill(Arr::only($source->getAttributes(), [
                'title', 'description', 'salary', 'location', 'category', 'experience',
                'category_id', 'location_id', 'salary_min', 'salary_max',
                'currency', 'salary_period', 'employment_type', 'work_arrangement',
            ]));
            $copy->creator()->associate($actor);
            if (!$copy->saveOrFail()) {
                throw new RuntimeException('Unable to duplicate job.');
            }
            $copy->skills()->sync($source->skills()->pluck('skills.id')->all());
            \App\Services\AuditTrail::record($actor, $company->id, 'job.duplicated', 'job', $copy->id, ['source_id' => $source->id]);
            $companyId = $company->id;
            DB::afterCommit(fn () => app(RecruitmentCache::class)->invalidate('company:counts:'.$companyId));

            return $copy;
        }, 3);
    }
}
