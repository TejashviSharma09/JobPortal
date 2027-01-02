<?php

namespace App\Jobs;

use App\Models\AIEngineRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\AI\AIEngineClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Gate;
use Throwable;

final class RunAIEngineRequest implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 60;

    public function __construct(public string $requestId) {}

    public function handle(AIEngineClient $client): void
    {
        if (!AIEngineRequest::query()->whereKey($this->requestId)->where('status','queued')
            ->update(['status'=>'running'])) return;
        $row = AIEngineRequest::query()->findOrFail($this->requestId);
        try {
            $user = User::query()->findOrFail($row->user_id);
            $company = Company::query()->findOrFail($row->company_id);
            Gate::forUser($user)->authorize('viewRecruitment', $company);
            if (in_array($row->feature, ['resume-parse','resume-gap'], true)
                && !config('ai_engine.private_text')) throw new \RuntimeException('Private text disabled');
            $result = $client->call('/v1/recruitment/'.$row->feature, (string)$company->id,
                (string)$user->id, 'generate', $row->payload, $row->id);
            // Re-check access before publishing a completed draft.
            Gate::forUser($user->fresh())->authorize('viewRecruitment', $company);
            $row->result=$result;
            AIEngineRequest::query()->whereKey($row->id)->where('status','running')
                ->update(['status'=>'succeeded','result'=>$row->getAttributes()['result'],'payload'=>null]);
        } catch (Throwable $e) {
            AIEngineRequest::query()->whereKey($row->id)->where('status','running')->update(['status'=>'failed','payload'=>null,'result'=>null]);
            // Do not log provider response bodies or document text.
        }
    }
    public function failed(?Throwable $e): void
    {
        AIEngineRequest::query()->whereKey($this->requestId)->whereIn('status',['queued','running'])
            ->update(['status'=>'failed','payload'=>null,'result'=>null]);
    }
}
