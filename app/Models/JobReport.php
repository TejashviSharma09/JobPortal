<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobReport extends Model
{
    protected $guarded = ['*'];
    public const REASONS = ['fraud', 'misleading', 'discrimination', 'spam', 'other'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class)->withTrashed();
    }
}
