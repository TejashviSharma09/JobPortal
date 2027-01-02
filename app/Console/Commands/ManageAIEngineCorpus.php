<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\JobApplication;
use App\Services\AI\AIEngineClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ManageAIEngineCorpus extends Command
{
    protected $signature='ai:corpus {company} {kind : knowledge or resume} {source} {--file= : Approved redacted local text file} {--delete}';
    protected $description='Operator-only sandbox corpus management; never import unapproved candidate files';
    public function handle(AIEngineClient $client): int {
        if (!config('ai_engine.enabled') || !config('ai_engine.vectors') || !config('ai_engine.private_text')) return self::FAILURE;
        $company=Company::query()->findOrFail($this->argument('company'));
        $kind=$this->argument('kind'); $source=(string)$this->argument('source');
        if (!in_array($kind,['resume','knowledge'],true)) return self::FAILURE;
        if ($kind==='resume' && !$this->option('delete') && !JobApplication::query()->whereKey($source)->whereHas('job',fn($q)=>$q->tenantResolved()->where('company_id',$company->id))->exists()) return self::FAILURE;
        $payload=['kind'=>$kind,'source_id'=>$source]; $action='delete';
        if (!$this->option('delete')) {
            if (!$this->option('file') || !$this->confirm('Confirm file is approved redacted/synthetic text for this company')) return self::FAILURE;
            $file=$this->option('file');
            if (!is_file($file)||filesize($file)>48000) return self::FAILURE;
            $text=file_get_contents($file);
            if ($text===false||!mb_check_encoding($text,'UTF-8')||mb_strlen($text)>12000) return self::FAILURE;
            $payload+=['title'=>'Approved source','text'=>$text,'revision'=>hash('sha256',$text)];
            $action='upsert';
        }
        try {
            $client->call('/v1/vectors/'.$action,(string)$company->id,'operator','vector:write',$payload,(string)Str::uuid());
            $this->info('Corpus operation complete'); return self::SUCCESS;
        } catch (\Throwable $e) { $this->error('Corpus operation failed');return self::FAILURE; }
    }
}
