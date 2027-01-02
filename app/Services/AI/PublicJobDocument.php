<?php

namespace App\Services\AI;

use App\Models\Job;

final class PublicJobDocument
{
    public static function from(Job $job): array {
        $text=mb_substr(trim(strip_tags($job->title."\n".$job->description."\n".$job->location)),0,12000);
        return ['kind'=>'job','source_id'=>(string)$job->id,'title'=>mb_substr($job->title,0,255),'text'=>$text,
            'revision'=>hash('sha256',$text)];
    }
}
