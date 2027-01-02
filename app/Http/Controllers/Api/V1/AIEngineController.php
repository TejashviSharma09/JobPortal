<?php

namespace App\Http\Controllers\Api\V1;

use App\Jobs\RunAIEngineRequest;
use App\Models\AIEngineRequest;
use App\Models\Company;
use App\Models\JobApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AIEngineController
{
    public function store(Request $request, Company $company)
    {
        abort_unless(config('ai_engine.enabled'), 404);
        Gate::authorize('viewRecruitment', $company);
        $data=$request->validate([
            'feature'=>['required',Rule::in(['job-description','resume-parse','resume-gap','interview-questions','analytics'])],
            'request_key'=>['required','uuid'],
            'title'=>['nullable','string','max:255'],
            'text'=>['nullable','string','max:12000'],
            'requirements'=>['nullable','array','max:20'],
            'requirements.*'=>['string','max:300'],
        ]);
        $feature=$data['feature'];
        abort_if(in_array($feature,['resume-parse','resume-gap'],true) && !config('ai_engine.private_text'),403);
        $payload=['title'=>$data['title']??'', 'text'=>$data['text']??'', 'requirements'=>array_values($data['requirements']??[])];
        if ($feature==='analytics') {
            $payload=['metrics'=>JobApplication::query()
                ->whereHas('job',fn($q)=>$q->tenantResolved()->where('company_id',$company->id))
                ->selectRaw('status, count(*) as total')->groupBy('status')->get()
                ->filter(fn($m)=>(int)$m->total>=5)
                ->mapWithKeys(fn($m)=>[$m->status->value=>(int)$m->total])->all()];
        }
        $hash=hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
        $scope=['company_id'=>$company->id,'user_id'=>$request->user()->id,'feature'=>$feature,'request_key'=>$data['request_key']];
        $row=DB::transaction(function() use($scope,$hash,$payload) {
            $row=AIEngineRequest::query()->firstOrCreate($scope, [
                'id'=>(string)Str::uuid(),'input_hash'=>$hash,'payload'=>$payload,'status'=>'queued',
            ]);
            abort_unless(hash_equals($row->input_hash,$hash),409);
            if ($row->wasRecentlyCreated) RunAIEngineRequest::dispatch($row->id)->afterCommit();
            return $row;
        });
        return response()->json(['id'=>$row->id,'status'=>$row->status],202);
    }
    public function show(Request $request, Company $company, string $id)
    {
        abort_unless(config('ai_engine.enabled'),404);
        Gate::authorize('viewRecruitment',$company);
        $row=AIEngineRequest::query()->where('company_id',$company->id)
            ->where('user_id',$request->user()->id)->findOrFail($id);
        abort_if(in_array($row->feature,['resume-parse','resume-gap'],true) && !config('ai_engine.private_text'),403);
        return response()->json(['id'=>$row->id,'status'=>$row->status,'result'=>$row->result]);
    }
}
