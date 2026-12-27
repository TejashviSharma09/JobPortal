<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateEducation extends Model
{
    protected $table = 'candidate_educations';

    protected $fillable = ['institution', 'qualification', 'started_on', 'ended_on'];

    protected function casts(): array
    {
        return ['started_on' => 'immutable_date', 'ended_on' => 'immutable_date'];
    }

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
