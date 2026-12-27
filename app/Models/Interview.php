<?php

namespace App\Models;

use App\Enums\InterviewStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Interview extends Model
{
    protected $guarded = ['*'];
    protected $hidden = ['feedback', 'rating', 'feedback_by', 'histories', 'updated_by'];

    protected function casts(): array
    {
        return [
            'status' => InterviewStatus::class,
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime',
            'reminder_due_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'revision' => 'integer', 'rating' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(InterviewHistory::class);
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('status', InterviewStatus::Scheduled->value);
    }

    public function localStart(): string
    {
        return $this->starts_at->setTimezone($this->timezone)->format('Y-m-d H:i P');
    }

    public function localEnd(): string
    {
        return $this->ends_at->setTimezone($this->timezone)->format('Y-m-d H:i P');
    }
}
