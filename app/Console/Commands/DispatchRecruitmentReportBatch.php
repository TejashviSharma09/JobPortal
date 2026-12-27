<?php

namespace App\Console\Commands;

use App\Jobs\GenerateRecruitmentReport;
use App\Jobs\NotifyRecruitmentReportReady;
use App\Models\Company;
use App\Models\RecruitmentReport;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

class DispatchRecruitmentReportBatch extends Command
{
    protected $signature = 'jobs:batch-reports {--actor-id= : Verified recruiter ID} {--company-id=* : Company IDs (1-20)}';
    protected $description = 'Operator-only bulk report requests, with one generate/notify chain per authorized company';

    public function handle(): int
    {
        $ids = $this->option('company-id');
        $actorId = filter_var($this->option('actor-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$actorId || count($ids) < 1 || count($ids) > 20) {
            $this->error('Provide an actor and 1-20 company IDs.');
            return self::FAILURE;
        }
        $ids = array_map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]), $ids);
        if (in_array(false, $ids, true) || count(array_unique($ids)) !== count($ids)) {
            $this->error('Company IDs must be positive and distinct.');
            return self::FAILURE;
        }
        $actor = User::find($actorId);
        $companies = Company::whereKey($ids)->get();
        if (!$actor || $companies->count() !== count($ids)
            || $companies->contains(fn ($company) => !Gate::forUser($actor)->allows('viewRecruitment', $company))) {
            $this->error('Actor is not authorized for every selected company.');
            return self::FAILURE;
        }

        // Persist all requests before dispatch. Do not create records for an
        // unauthorized subset; each worker rechecks the original requester.
        $reports = DB::transaction(function () use ($companies, $actor) {
            return $companies->map(fn ($company) => RecruitmentReport::forceCreate([
                'company_id' => $company->id, 'requested_by' => $actor->id, 'status' => 'pending',
            ]))->pluck('id')->all();
        });
        $chains = array_map(fn ($id) => [new GenerateRecruitmentReport($id), new NotifyRecruitmentReportReady($id)], $reports);
        try {
            $batch = Bus::batch($chains)->name('Recruitment exports')->allowFailures()
                ->onConnection(config('queue.default'))->onQueue('reports')->dispatch();
        } catch (Throwable) {
            RecruitmentReport::whereKey($reports)->where('status', 'pending')->update(['status' => 'failed']);
            $this->error('Batch dispatch failed; inspect persisted report IDs before retrying: '.implode(', ', $reports));
            return self::FAILURE;
        }
        $this->info('Batch ID: '.$batch->id);
        $this->info('Report IDs: '.implode(', ', $reports));

        return self::SUCCESS;
    }
}
