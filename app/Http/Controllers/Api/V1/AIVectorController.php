<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Job;
use App\Models\Company;
use App\Models\JobApplication;
use App\Services\AI\PublicJobDocument;
use App\Services\AI\AIEngineClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class AIVectorController
{
    public function search(Request $request, AIEngineClient $client)
    {
        abort_unless(config('ai_engine.enabled')&&config('ai_engine.vectors'),404);
        $v=$request->validate(['query'=>'required_without:job_id|string|max:1000','job_id'=>'nullable|integer|min:1','hybrid'=>'nullable|boolean']);
        $seed=isset($v['job_id'])?Job::query()->publiclyVisible()->findOrFail($v['job_id']):null;
        $payload=['kind'=>'job','query'=>$seed?mb_substr(PublicJobDocument::from($seed)['text'],0,1000):$v['query'],'limit'=>20,'hybrid'=>$v['hybrid']??false];
        if ($seed) $payload['exclude_id']=(string)$seed->id;
        try {
            $r=$client->call('/v1/vectors/'.($seed?'similar':'search'),'public',(string)$request->user()->id,'vector:read',$payload,(string)Str::uuid());
        } catch (\Throwable $e) { return response()->json(['message'=>'Semantic search unavailable; use standard job search.'],503); }
        $hits=collect($r['hits']??[])->filter(fn($h)=>is_array($h)&&isset($h['source_id'],$h['revision'])&&ctype_digit((string)$h['source_id']));
        $jobs=Job::query()->publiclyVisible()->whereIn('id',$hits->pluck('source_id')->unique()->take(20))->get()->keyBy('id');
        // Never render vector-stored public text; rehydrate from the canonical, currently visible version.
        $data=$hits->unique('source_id')->map(function($h) use($jobs) {
            $job=$jobs->get((int)$h['source_id']);
            if (!$job || !hash_equals(PublicJobDocument::from($job)['revision'],(string)$h['revision'])) return null;
            return ['id'=>$job->id,'title'=>$job->title,'location'=>$job->location];
        })->filter()->values();
        return response()->json(['data'=>$data]);
    }

    public function evidence(Request $request, Company $company, JobApplication $application, AIEngineClient $client)
    {
        abort_unless(config('ai_engine.enabled')&&config('ai_engine.vectors')&&config('ai_engine.private_text'),404);
        Gate::authorize('viewRecruitment',$company);
        Gate::authorize('viewRecruitmentDetails',$application);
        abort_unless($application->job()->where('company_id',$company->id)->exists(),404);
        abort_if($application->status->isTerminal(),403);
        $v=$request->validate(['query'=>'required|string|max:1000','hybrid'=>'nullable|boolean']);
        try {
            $r=$client->call('/v1/vectors/search',(string)$company->id,(string)$request->user()->id,'vector:read',
                ['kind'=>'resume','source_ids'=>[(string)$application->id],'query'=>$v['query'],'hybrid'=>$v['hybrid']??false,'limit'=>8],(string)Str::uuid());
        } catch (\Throwable $e) { abort(503,'Evidence search unavailable'); }
        return response()->json(['data'=>collect($r['hits']??[])->filter(fn($h)=>(string)($h['source_id']??'')===(string)$application->id)
            ->map(fn($h)=>['text'=>$h['text'],'source_id'=>$h['source_id'],'revision'=>$h['revision']])->values()]);
    }

    public function answer(Request $request, Company $company, AIEngineClient $client)
    {
        abort_unless(config('ai_engine.enabled')&&config('ai_engine.vectors')&&config('ai_engine.private_text'),404);
        Gate::authorize('viewRecruitment',$company);
        $v=$request->validate(['query'=>'required|string|max:1000']);
        try {
            return response()->json($client->call('/v1/vectors/answer',(string)$company->id,(string)$request->user()->id,'vector:answer',
                ['kind'=>'knowledge','query'=>$v['query'],'limit'=>5],(string)Str::uuid()));
        } catch (\Throwable $e) { abort(503,'Knowledge answer unavailable'); }
    }
}
