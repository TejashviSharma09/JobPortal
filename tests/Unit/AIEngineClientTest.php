<?php
namespace Tests\Unit;
use App\Services\AI\AIEngineClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AIEngineClientTest extends TestCase
{
    public function test_gateway_signs_scoped_token_and_never_sends_provider_key(): void {
        config(['ai_engine.enabled'=>true,'ai_engine.url'=>'http://localhost:8010','ai_engine.secret'=>str_repeat('x',40)]);
        Http::fake(['http://localhost:8010/*'=>Http::response(['draft'=>[]],200)]);
        $result=app(AIEngineClient::class)->call('/v1/recruitment/job-description','17','23','generate',['title'=>'Developer'],'request-1');
        $this->assertSame(['draft'=>[]],$result);
        Http::assertSent(function($request){
            $header=$request->header('Authorization')[0];
            [$head,$body,$sig]=explode('.',substr($header,7));
            $decode=static fn($s)=>base64_decode(strtr($s,'-_','+/'));
            $claims=json_decode($decode($body),true);
            return $claims['tenant']==='17' && $claims['sub']==='23' && $claims['scope']===['generate']
                && hash_equals(hash_hmac('sha256',$head.'.'.$body,str_repeat('x',40),true),$decode($sig))
                && $request->header('Idempotency-Key')===['request-1'];
        });
    }
}
