<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateWorkExperience extends Model
{
    protected $table = 'candidate_work_experiences';

    protected $fillable = ['employer', 'title', 'started_on', 'ended_on'];

    protected function casts(): array
    {
        return ['started_on' => 'immutable_date', 'ended_on' => 'immutable_date'];
    }

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
