<?php
namespace App\Http\Controllers\Api\V1;

use App\Models\Company;
use App\Services\AI\AIEngineClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class AIDocumentController
{
    public function extract(Request $request, Company $company, AIEngineClient $client)
    {
        abort_unless(config('ai_engine.enabled') && config('ai_engine.documents'),404);
        Gate::authorize('viewRecruitment',$company);
        $request->validate(['pdf'=>'required|file|mimetypes:application/pdf|max:4882','approved_synthetic'=>'required|accepted']);
        $data=file_get_contents($request->file('pdf')->getRealPath());
        abort_unless(is_string($data) && strlen($data)<=5000000 && str_starts_with($data,'%PDF-'),422);
        try {
            $result=$client->call('/v1/documents/extract',(string)$company->id,(string)$request->user()->id,'document:extract',
                ['pdf_b64'=>base64_encode($data)],(string)Str::uuid(),110);
        } catch (\Throwable $e) { abort(503,'Extraction unavailable. Use text input or retry later.'); }
        Gate::authorize('viewRecruitment',$company);
        return response()->json($result)->header('Cache-Control','no-store');
    }
}
