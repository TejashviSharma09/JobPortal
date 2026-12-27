<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SavedSearch extends Model
{
    protected $guarded = ['*'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'filters' => 'array', 'alerts_enabled' => 'boolean', 'revision' => 'integer',
            'last_checked_at' => 'immutable_datetime', 'next_alert_at' => 'immutable_datetime',
            'last_match_count' => 'integer',
        ];
    }
}
