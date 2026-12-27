<?php

namespace App\Models;

use App\Enums\EvaluationRecommendation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationEvaluation extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'technical_score' => 'integer',
            'experience_score' => 'integer',
            'communication_score' => 'integer',
            'recommendation' => EvaluationRecommendation::class,
            'revision' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
