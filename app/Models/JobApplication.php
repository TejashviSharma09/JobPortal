<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobApplication extends Model
{
    /** @use HasFactory<\Database\Factories\JobApplicationFactory> */
    use HasFactory;

    protected $fillable = ["user_id", "job_id", "expected_salary", "cv_path"];

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function job() : BelongsTo {
        return $this->belongsTo(Job::class)->withTrashed();
    }

    public function user() : BelongsTo {
        return $this->belongsTo(User::class);
    }
}
