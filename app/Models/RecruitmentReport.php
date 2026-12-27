<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitmentReport extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['path', 'run_token', 'job_token'];

    protected function casts(): array
    {
        return ['completed_at' => 'immutable_datetime', 'cohort_days' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
